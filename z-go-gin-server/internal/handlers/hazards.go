package handlers

import (
	"context"
	"math"
	"net/http"
	"strconv"
	"time"

	httpmw "hazards-api/internal/http"
	"hazards-api/internal/types"

	"github.com/gin-gonic/gin"
	"github.com/jackc/pgx/v5/pgxpool"
)

type HazardsHandler struct {
	Pool *pgxpool.Pool
}

func NewHazardsHandler(pool *pgxpool.Pool) *HazardsHandler {
	return &HazardsHandler{Pool: pool}
}

func (h *HazardsHandler) Store(c *gin.Context) {
	var req types.HazardStoreRequest
	if err := c.ShouldBindJSON(&req); err != nil {
		c.JSON(http.StatusBadRequest, gin.H{"message": err.Error()})
		return
	}

	sev := 1
	if req.Severity != nil {
		sev = *req.Severity
	}
	if sev < 1 {
		sev = 1
	}
	if sev > 5 {
		sev = 5
	}

	ctx, cancel := context.WithTimeout(c.Request.Context(), 6*time.Second)
	defer cancel()

	tx, err := h.Pool.Begin(ctx)
	if err != nil {
		c.JSON(http.StatusInternalServerError, gin.H{"message": "tx begin failed"})
		return
	}
	defer func() { _ = tx.Rollback(ctx) }()

	// 1) resolve device (must be authenticated anyway, but keep consistent with payload device_uuid)
	deviceIDAny, _ := c.Get(httpmw.CtxDeviceIDKey)
	deviceID := deviceIDAny.(int64)

	// update device metadata + increment submissions_count
	_, _ = tx.Exec(ctx, `
		UPDATE devices SET
			platform = COALESCE($2, platform),
			app_version = COALESCE($3, app_version),
			device_model = COALESCE($4, device_model),
			os_version = COALESCE($5, os_version),
			locale = COALESCE($6, locale),
			push_token = COALESCE($7, push_token),
			push_token_synced_at = CASE WHEN $7 IS NULL THEN push_token_synced_at ELSE now() END,
			last_seen_at = now(),
			submissions_count = submissions_count + 1,
			updated_at = now()
		WHERE id = $1
	`, deviceID, req.Platform, req.AppVersion, req.DeviceModel, req.OSVersion, req.Locale, req.PushToken)

	thresholdMeters := 5.0

	// 2) find closest candidate within threshold using PostGIS (fast + accurate)
	var closestID int64
	var closestReports int
	var closestSeverity int
	var closestNote *string
	var closestDistance float64

	err = tx.QueryRow(ctx, `
		SELECT id, reports_count, severity, note,
			   ST_Distance(geog, ST_SetSRID(ST_MakePoint($2,$1),4326)::geography) AS d
		FROM road_hazards
		WHERE is_active = true
		  AND road_hazard_category_id = $3
		  AND ST_DWithin(geog, ST_SetSRID(ST_MakePoint($2,$1),4326)::geography, $4)
		ORDER BY d ASC
		LIMIT 1
	`, req.Lat, req.Lng, req.RoadHazardCategoryID, thresholdMeters).Scan(
		&closestID, &closestReports, &closestSeverity, &closestNote, &closestDistance,
	)

	merged := false
	var hazardID int64

	if err == nil {
		// merge
		oldCount := maxInt(closestReports, 1)
		newCount := oldCount + 1
		newSeverity := int(math.Round(((float64(closestSeverity)*float64(oldCount))+float64(sev))/float64(newCount)))

		var noteAppend *string
		if req.Note != nil && *req.Note != "" {
			if closestNote == nil || *closestNote == "" {
				noteAppend = req.Note
			} else {
				combined := *closestNote + "\n" + *req.Note
				noteAppend = &combined
			}
		} else {
			noteAppend = closestNote
		}

		_, err = tx.Exec(ctx, `
			UPDATE road_hazards SET
				severity = $2,
				reports_count = $3,
				last_reported_at = now(),
				note = $4,
				device_id = $5,
				updated_at = now()
			WHERE id = $1
		`, closestID, newSeverity, newCount, noteAppend, deviceID)

		if err != nil {
			c.JSON(http.StatusInternalServerError, gin.H{"message": "merge update failed", "error": err.Error()})
			return
		}

		hazardID = closestID
		merged = true
	} else {
		// create new hazard
		err = tx.QueryRow(ctx, `
			INSERT INTO road_hazards (
				road_hazard_category_id, device_id, severity, note, lat, lng,
				reports_count, last_reported_at, is_active
			) VALUES ($1,$2,$3,$4,$5,$6,1,now(),true)
			RETURNING id
		`, req.RoadHazardCategoryID, deviceID, sev, req.Note, req.Lat, req.Lng).Scan(&hazardID)

		if err != nil {
			c.JSON(http.StatusInternalServerError, gin.H{"message": "insert hazard failed", "error": err.Error()})
			return
		}

		closestDistance = 0
	}

	// 3) insert history (always)
	_, err = tx.Exec(ctx, `
		INSERT INTO road_hazard_histories (
			road_hazard_id, road_hazard_category_id, device_id, severity, note, lat, lng,
			source_ip, user_agent
		) VALUES ($1,$2,$3,$4,$5,$6,$7,$8,$9)
	`, hazardID, req.RoadHazardCategoryID, deviceID, sev, req.Note, req.Lat, req.Lng, c.ClientIP(), c.GetHeader("User-Agent"))

	if err != nil {
		c.JSON(http.StatusInternalServerError, gin.H{"message": "insert history failed", "error": err.Error()})
		return
	}

	if err := tx.Commit(ctx); err != nil {
		c.JSON(http.StatusInternalServerError, gin.H{"message": "tx commit failed"})
		return
	}

	// return hazard (with category + device snapshot like your Laravel)
	hazard, metaErr := h.fetchHazardWithCategoryAndDevice(c.Request.Context(), hazardID, deviceID)
	if metaErr != nil {
		c.JSON(http.StatusOK, gin.H{"data": gin.H{"id": hazardID}, "meta": gin.H{"merged": merged}})
		return
	}

	status := http.StatusCreated
	if merged {
		status = http.StatusOK
	}
	c.JSON(status, gin.H{
		"data": hazard,
		"meta": gin.H{
			"merged":     merged,
			"distance_m": func() any { if merged { return closestDistance }; return nil }(),
		},
	})
}

func (h *HazardsHandler) Nearby(c *gin.Context) {
	var q types.HazardNearbyQuery
	if err := c.ShouldBindQuery(&q); err != nil {
		c.JSON(http.StatusBadRequest, gin.H{"message": err.Error()})
		return
	}
	if q.RadiusKm <= 0 {
		q.RadiusKm = 10
	}
	if q.Zoom == 0 {
		q.Zoom = 15
	}
	if q.Mode == "" {
		q.Mode = "auto"
	}
	if q.Limit <= 0 {
		q.Limit = 1000
	}
	if q.Limit > 5000 {
		q.Limit = 5000
	}

	radiusMeters := q.RadiusKm * 1000.0

	ctx, cancel := context.WithTimeout(c.Request.Context(), 4*time.Second)
	defer cancel()

	// total count (for auto)
	var total int
	_ = h.Pool.QueryRow(ctx, `
		SELECT COUNT(*)
		FROM road_hazards
		WHERE is_active = true
		  AND geog IS NOT NULL
		  AND ST_DWithin(geog, ST_SetSRID(ST_MakePoint($2,$1),4326)::geography, $3)
	`, q.Lat, q.Lng, radiusMeters).Scan(&total)

	mode := q.Mode
	if mode == "auto" {
		if q.Zoom >= 14 || total <= 400 {
			mode = "points"
		} else {
			mode = "clusters"
		}
	}

	deviceIDAny, _ := c.Get(httpmw.CtxDeviceIDKey)
	deviceID := deviceIDAny.(int64)

	if mode == "clusters" {
		cellDeg := cellDegByZoom(q.Zoom)

		rows, err := h.Pool.Query(ctx, `
			SELECT
				COUNT(*) as count,
				ST_Y(ST_Centroid(ST_Collect(geog::geometry))) as lat,
				ST_X(ST_Centroid(ST_Collect(geog::geometry))) as lng
			FROM road_hazards
			WHERE is_active = true
			  AND geog IS NOT NULL
			  AND ST_DWithin(geog, ST_SetSRID(ST_MakePoint($2,$1),4326)::geography, $3)
			GROUP BY ST_SnapToGrid(geog::geometry, $4)
			LIMIT 500
		`, q.Lat, q.Lng, radiusMeters, cellDeg)

		if err != nil {
			c.JSON(http.StatusInternalServerError, gin.H{"message": "db error", "error": err.Error()})
			return
		}
		defer rows.Close()

		out := make([]gin.H, 0, 256)
		for rows.Next() {
			var count int
			var lat, lng float64
			if err := rows.Scan(&count, &lat, &lng); err != nil {
				continue
			}
			out = append(out, gin.H{"lat": lat, "lng": lng, "count": count})
		}

		c.JSON(http.StatusOK, gin.H{
			"mode": "clusters",
			"meta": gin.H{
				"total_in_radius":   total,
				"radius_km":         q.RadiusKm,
				"zoom":              q.Zoom,
				"cell_deg":          cellDeg,
				"returned_clusters": len(out),
				"limit":             500,
			},
			"data": out,
		})
		return
	}

	// points
	rows, err := h.Pool.Query(ctx, `
		SELECT
			h.id, h.road_hazard_category_id, h.device_id, h.severity, h.note,
			h.lat::float8, h.lng::float8, h.reports_count, h.last_reported_at, h.created_at, h.updated_at,
			CASE WHEN h.device_id = $4 THEN 1 ELSE 0 END as is_mine,
			c.id, c.name_en, c.name_fr, c.name_ar, c.slug, c.icon
		FROM road_hazards h
		JOIN road_hazard_categories c ON c.id = h.road_hazard_category_id
		WHERE h.is_active = true
		  AND h.geog IS NOT NULL
		  AND ST_DWithin(h.geog, ST_SetSRID(ST_MakePoint($2,$1),4326)::geography, $3)
		ORDER BY h.reports_count DESC, h.id DESC
		LIMIT $5
	`, q.Lat, q.Lng, radiusMeters, deviceID, q.Limit)

	if err != nil {
		c.JSON(http.StatusInternalServerError, gin.H{"message": "db error", "error": err.Error()})
		return
	}
	defer rows.Close()

	out := make([]gin.H, 0, 512)
	for rows.Next() {
		var (
			id, catID, devID int64
			sev int
			note *string
			lat, lng float64
			reports int
			lastReportedAt *time.Time
			createdAt, updatedAt time.Time
			isMine int
			cid int64
			nameEn, nameFr, nameAr, slug string
			icon *string
		)
		if err := rows.Scan(&id, &catID, &devID, &sev, &note, &lat, &lng, &reports, &lastReportedAt, &createdAt, &updatedAt, &isMine,
			&cid, &nameEn, &nameFr, &nameAr, &slug, &icon); err != nil {
			continue
		}

		out = append(out, gin.H{
			"id": id,
			"road_hazard_category_id": catID,
			"device_id": devID,
			"severity": sev,
			"note": note,
			"lat": lat,
			"lng": lng,
			"reports_count": reports,
			"last_reported_at": isoOrNil(lastReportedAt),
			"created_at": createdAt.UTC().Format(time.RFC3339Nano),
			"updated_at": updatedAt.UTC().Format(time.RFC3339Nano),
			"is_mine": isMine,
			"category": gin.H{
				"id": cid,
				"name_en": nameEn,
				"name_fr": nameFr,
				"name_ar": nameAr,
				"slug": slug,
				"icon": icon,
			},
		})
	}

	c.JSON(http.StatusOK, gin.H{
		"mode": "points",
		"meta": gin.H{
			"returned_count":  len(out),
			"total_in_radius": total,
			"radius_km":       q.RadiusKm,
			"zoom":            q.Zoom,
			"limit":           q.Limit,
		},
		"data": out,
	})
}

func (h *HazardsHandler) Show(c *gin.Context) {
	id, _ := strconv.ParseInt(c.Param("hazard"), 10, 64)
	deviceIDAny, _ := c.Get(httpmw.CtxDeviceIDKey)
	deviceID := deviceIDAny.(int64)

	hazard, err := h.fetchHazardWithCategoryAndDevice(c.Request.Context(), id, deviceID)
	if err != nil {
		c.JSON(http.StatusNotFound, gin.H{"message": "not found"})
		return
	}
	c.JSON(http.StatusOK, gin.H{"data": hazard})
}

func (h *HazardsHandler) Rate(c *gin.Context) {
	id, _ := strconv.ParseInt(c.Param("hazard"), 10, 64)

	var body struct {
		DeviceUUID string  `json:"device_uuid" binding:"required"`
		Severity   *int    `json:"severity"`
		Note       *string `json:"note"`
		Lat        *float64 `json:"lat"`
		Lng        *float64 `json:"lng"`
		Platform    *string `json:"platform"`
		AppVersion  *string `json:"app_version"`
		DeviceModel *string `json:"device_model"`
		OSVersion   *string `json:"os_version"`
		Locale      *string `json:"locale"`
		PushToken   *string `json:"push_token"`
	}
	if err := c.ShouldBindJSON(&body); err != nil {
		c.JSON(http.StatusBadRequest, gin.H{"message": err.Error()})
		return
	}

	ctx, cancel := context.WithTimeout(c.Request.Context(), 6*time.Second)
	defer cancel()

	tx, err := h.Pool.Begin(ctx)
	if err != nil {
		c.JSON(http.StatusInternalServerError, gin.H{"message": "tx begin failed"})
		return
	}
	defer func() { _ = tx.Rollback(ctx) }()

	deviceIDAny, _ := c.Get(httpmw.CtxDeviceIDKey)
	deviceID := deviceIDAny.(int64)

	// bump device metadata + counter
	_, _ = tx.Exec(ctx, `
		UPDATE devices SET
			platform = COALESCE($2, platform),
			app_version = COALESCE($3, app_version),
			device_model = COALESCE($4, device_model),
			os_version = COALESCE($5, os_version),
			locale = COALESCE($6, locale),
			push_token = COALESCE($7, push_token),
			push_token_synced_at = CASE WHEN $7 IS NULL THEN push_token_synced_at ELSE now() END,
			last_seen_at = now(),
			submissions_count = submissions_count + 1,
			updated_at = now()
		WHERE id = $1
	`, deviceID, body.Platform, body.AppVersion, body.DeviceModel, body.OSVersion, body.Locale, body.PushToken)

	// load current hazard
	var oldSeverity, oldCount int
	var hazardLat, hazardLng float64
	var categoryID int64
	err = tx.QueryRow(ctx, `
		SELECT severity, reports_count, lat::float8, lng::float8, road_hazard_category_id
		FROM road_hazards
		WHERE id = $1 AND is_active = true
	`, id).Scan(&oldSeverity, &oldCount, &hazardLat, &hazardLng, &categoryID)
	if err != nil {
		c.JSON(http.StatusNotFound, gin.H{"message": "not found"})
		return
	}

	sev := oldSeverity
	if body.Severity != nil {
		sev = *body.Severity
	}
	if sev < 1 { sev = 1 }
	if sev > 5 { sev = 5 }

	newCount := maxInt(oldCount, 1) + 1
	newSeverity := int(math.Round(((float64(oldSeverity)*float64(oldCount))+float64(sev))/float64(newCount)))

	// note append
	var newNote any = nil
	if body.Note != nil && *body.Note != "" {
		// append in SQL
		newNote = *body.Note
	}

	_, err = tx.Exec(ctx, `
		UPDATE road_hazards SET
			severity = $2,
			reports_count = $3,
			last_reported_at = now(),
			note = CASE
				WHEN $4::text IS NULL THEN note
				WHEN note IS NULL OR note = '' THEN $4
				ELSE note || E'\n' || $4
			END,
			device_id = $5,
			updated_at = now()
		WHERE id = $1
	`, id, newSeverity, newCount, newNote, deviceID)
	if err != nil {
		c.JSON(http.StatusInternalServerError, gin.H{"message": "update failed", "error": err.Error()})
		return
	}

	// history uses incoming lat/lng if provided, else hazard lat/lng
	hLat := hazardLat
	hLng := hazardLng
	if body.Lat != nil { hLat = *body.Lat }
	if body.Lng != nil { hLng = *body.Lng }

	_, err = tx.Exec(ctx, `
		INSERT INTO road_hazard_histories (
			road_hazard_id, road_hazard_category_id, device_id, severity, note, lat, lng, source_ip, user_agent
		) VALUES ($1,$2,$3,$4,$5,$6,$7,$8,$9)
	`, id, categoryID, deviceID, sev, body.Note, hLat, hLng, c.ClientIP(), c.GetHeader("User-Agent"))
	if err != nil {
		c.JSON(http.StatusInternalServerError, gin.H{"message": "history failed", "error": err.Error()})
		return
	}

	if err := tx.Commit(ctx); err != nil {
		c.JSON(http.StatusInternalServerError, gin.H{"message": "commit failed"})
		return
	}

	hazard, _ := h.fetchHazardWithCategoryAndDevice(c.Request.Context(), id, deviceID)
	c.JSON(http.StatusOK, gin.H{"data": hazard, "meta": gin.H{"action": "rated"}})
}

func (h *HazardsHandler) Delete(c *gin.Context) {
	id, _ := strconv.ParseInt(c.Param("hazard"), 10, 64)

	ctx, cancel := context.WithTimeout(c.Request.Context(), 3*time.Second)
	defer cancel()

	ct, err := h.Pool.Exec(ctx, `UPDATE road_hazards SET is_active=false, updated_at=now() WHERE id=$1`, id)
	if err != nil || ct.RowsAffected() == 0 {
		c.JSON(http.StatusNotFound, gin.H{"message": "not found"})
		return
	}
	c.JSON(http.StatusOK, gin.H{"message": "Hazard deactivated"})
}

func (h *HazardsHandler) fetchHazardWithCategoryAndDevice(ctx context.Context, hazardID int64, deviceID int64) (gin.H, error) {
	ctx, cancel := context.WithTimeout(ctx, 3*time.Second)
	defer cancel()

	var (
		id, catID, devID int64
		sev int
		note *string
		lat, lng float64
		reports int
		lastReportedAt *time.Time
		createdAt, updatedAt time.Time
		cid int64
		nameEn, nameFr, nameAr, slug string
		icon *string
		did int64
		duuid string
		dplat, dav *string
		dlocale *string
		dsub int
		dlast *time.Time
	)
	err := h.Pool.QueryRow(ctx, `
		SELECT
			h.id, h.road_hazard_category_id, h.device_id, h.severity, h.note,
			h.lat::float8, h.lng::float8, h.reports_count, h.last_reported_at, h.created_at, h.updated_at,
			c.id, c.name_en, c.name_fr, c.name_ar, c.slug, c.icon,
			d.id, d.uuid, d.platform, d.app_version, d.locale, d.submissions_count, d.last_seen_at
		FROM road_hazards h
		JOIN road_hazard_categories c ON c.id = h.road_hazard_category_id
		LEFT JOIN devices d ON d.id = h.device_id
		WHERE h.id = $1
		LIMIT 1
	`, hazardID).Scan(
		&id, &catID, &devID, &sev, &note, &lat, &lng, &reports, &lastReportedAt, &createdAt, &updatedAt,
		&cid, &nameEn, &nameFr, &nameAr, &slug, &icon,
		&did, &duuid, &dplat, &dav, &dlocale, &dsub, &dlast,
	)
	if err != nil {
		return nil, err
	}

	return gin.H{
		"id": id,
		"road_hazard_category_id": catID,
		"severity": sev,
		"note": note,
		"lat": lat,
		"lng": lng,
		"reports_count": reports,
		"last_reported_at": isoOrNil(lastReportedAt),
		"is_active": true,
		"created_at": createdAt.UTC().Format(time.RFC3339Nano),
		"updated_at": updatedAt.UTC().Format(time.RFC3339Nano),
		"category": gin.H{
			"id": cid,
			"name_en": nameEn,
			"name_fr": nameFr,
			"name_ar": nameAr,
			"slug": slug,
			"icon": icon,
		},
		"device": gin.H{
			"id": did,
			"uuid": duuid,
			"platform": dplat,
			"app_version": dav,
			"locale": dlocale,
			"submissions_count": dsub,
			"last_seen_at": isoOrNil(dlast),
		},
		"meta": gin.H{
			"is_mine": func() int { if devID == deviceID { return 1 }; return 0 }(),
		},
	}, nil
}

func cellDegByZoom(zoom int) float64 {
	switch {
	case zoom <= 5:
		return 2.0
	case zoom <= 6:
		return 1.0
	case zoom <= 7:
		return 0.5
	case zoom <= 8:
		return 0.25
	case zoom <= 9:
		return 0.15
	case zoom <= 10:
		return 0.10
	case zoom <= 11:
		return 0.05
	case zoom <= 12:
		return 0.02
	case zoom <= 13:
		return 0.01
	default:
		return 0.005
	}
}

func isoOrNil(t *time.Time) any {
	if t == nil {
		return nil
	}
	return t.UTC().Format(time.RFC3339Nano)
}

func maxInt(a, b int) int {
	if a > b { return a }
	return b
}
