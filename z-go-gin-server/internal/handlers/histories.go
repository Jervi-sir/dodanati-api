package handlers

import (
	"context"
	"net/http"
	"strconv"
	"time"

	httpmw "hazards-api/internal/http"

	"github.com/gin-gonic/gin"
	"github.com/jackc/pgx/v5/pgxpool"
)

type HistoriesHandler struct {
	Pool *pgxpool.Pool
}

func NewHistoriesHandler(pool *pgxpool.Pool) *HistoriesHandler {
	return &HistoriesHandler{Pool: pool}
}

func (h *HistoriesHandler) MyHistory(c *gin.Context) {
	deviceIDAny, _ := c.Get(httpmw.CtxDeviceIDKey)
	deviceID := deviceIDAny.(int64)

	perPage, _ := strconv.Atoi(c.DefaultQuery("per_page", "20"))
	if perPage <= 0 {
		perPage = 20
	}
	if perPage > 50 {
		perPage = 50
	}
	page, _ := strconv.Atoi(c.DefaultQuery("page", "1"))
	if page <= 0 {
		page = 1
	}
	offset := (page - 1) * perPage

	ctx, cancel := context.WithTimeout(c.Request.Context(), 4*time.Second)
	defer cancel()

	var total int
	_ = h.Pool.QueryRow(ctx, `SELECT COUNT(*) FROM road_hazard_histories WHERE device_id = $1`, deviceID).Scan(&total)

	rows, err := h.Pool.Query(ctx, `
		SELECT
			h.id, h.road_hazard_id, h.road_hazard_category_id, h.severity, h.note,
			h.lat::float8, h.lng::float8, h.created_at,
			c.id, c.slug, c.name_en, c.name_fr, c.name_ar, c.icon
		FROM road_hazard_histories h
		JOIN road_hazard_categories c ON c.id = h.road_hazard_category_id
		WHERE h.device_id = $1
		ORDER BY h.created_at DESC
		LIMIT $2 OFFSET $3
	`, deviceID, perPage, offset)

	if err != nil {
		c.JSON(http.StatusInternalServerError, gin.H{"message": "db error", "error": err.Error()})
		return
	}
	defer rows.Close()

	out := make([]gin.H, 0, perPage)
	for rows.Next() {
		var (
			id, hazardID, catID int64
			sev int
			note *string
			lat, lng float64
			createdAt time.Time

			cid int64
			slug, en, fr, ar string
			icon *string
		)
		_ = rows.Scan(&id, &hazardID, &catID, &sev, &note, &lat, &lng, &createdAt,
			&cid, &slug, &en, &fr, &ar, &icon)

		out = append(out, gin.H{
			"id": id,
			"hazard_id": hazardID,
			"severity": sev,
			"note": note,
			"lat": lat,
			"lng": lng,
			"created_at": createdAt.UTC().Format(time.RFC3339Nano),
			"category": gin.H{
				"id": cid, "slug": slug, "name_en": en, "name_fr": fr, "name_ar": ar, "icon": icon,
			},
		})
	}

	lastPage := (total + perPage - 1) / perPage
	var next any = nil
	if page < lastPage {
		next = page + 1
	}

	c.JSON(http.StatusOK, gin.H{
		"data": out,
		"meta": gin.H{
			"current_page": page,
			"per_page":     perPage,
			"total":        total,
			"last_page":    lastPage,
			"next_page":    next,
		},
	})
}
