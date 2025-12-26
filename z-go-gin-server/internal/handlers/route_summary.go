package handlers

import (
	"context"
	"math"
	"net/http"
	"time"

	"github.com/gin-gonic/gin"
	"github.com/jackc/pgx/v5/pgxpool"
)

type RouteSummaryHandler struct {
	Pool *pgxpool.Pool
}

func NewRouteSummaryHandler(pool *pgxpool.Pool) *RouteSummaryHandler {
	return &RouteSummaryHandler{Pool: pool}
}

func (h *RouteSummaryHandler) Summary(c *gin.Context) {
	var req struct {
		FromLat float64  `json:"from_lat" binding:"required"`
		FromLng float64  `json:"from_lng" binding:"required"`
		ToLat   float64  `json:"to_lat" binding:"required"`
		ToLng   float64  `json:"to_lng" binding:"required"`
		CorridorWidthM *float64 `json:"corridor_width_m"`
	}
	if err := c.ShouldBindJSON(&req); err != nil {
		c.JSON(http.StatusBadRequest, gin.H{"message": err.Error()})
		return
	}

	corridor := 80.0
	if req.CorridorWidthM != nil {
		corridor = *req.CorridorWidthM
	}

	deltaLat := corridor / 111_320.0
	midLatRad := (req.FromLat + req.ToLat) / 2.0 * (math.Pi / 180.0)
	metersPerDegLng := 111_320.0 * math.Cos(midLatRad)
	deltaLng := corridor / math.Max(metersPerDegLng, 1.0)

	minLat := math.Min(req.FromLat, req.ToLat) - deltaLat
	maxLat := math.Max(req.FromLat, req.ToLat) + deltaLat
	minLng := math.Min(req.FromLng, req.ToLng) - deltaLng
	maxLng := math.Max(req.FromLng, req.ToLng) + deltaLng

	ctx, cancel := context.WithTimeout(c.Request.Context(), 5*time.Second)
	defer cancel()

	rows, err := h.Pool.Query(ctx, `
		SELECT h.road_hazard_category_id, h.lat::float8, h.lng::float8
		FROM road_hazards h
		WHERE h.is_active = true
		  AND h.lat BETWEEN $1 AND $2
		  AND h.lng BETWEEN $3 AND $4
	`, minLat, maxLat, minLng, maxLng)
	if err != nil {
		c.JSON(http.StatusInternalServerError, gin.H{"message": "db error", "error": err.Error()})
		return
	}
	defer rows.Close()

	counts := map[int64]int{}
	total := 0

	for rows.Next() {
		var catID int64
		var latP, lngP float64
		_ = rows.Scan(&catID, &latP, &lngP)

		if distanceToSegmentMeters(req.FromLat, req.FromLng, req.ToLat, req.ToLng, latP, lngP) <= corridor {
			counts[catID]++
			total++
		}
	}

	// load categories names for response
	catRows, _ := h.Pool.Query(ctx, `
		SELECT id, slug, name_en, name_fr, name_ar
		FROM road_hazard_categories
		WHERE id = ANY($1)
	`, keys(counts))

	byCat := make([]gin.H, 0, len(counts))
	if catRows != nil {
		defer catRows.Close()
		for catRows.Next() {
			var id int64
			var slug, en, fr, ar string
			_ = catRows.Scan(&id, &slug, &en, &fr, &ar)
			byCat = append(byCat, gin.H{
				"category_id": id,
				"slug": slug,
				"name_en": en,
				"name_fr": fr,
				"name_ar": ar,
				"count": counts[id],
			})
		}
	}

	c.JSON(http.StatusOK, gin.H{
		"data": gin.H{
			"from": gin.H{"lat": req.FromLat, "lng": req.FromLng},
			"to":   gin.H{"lat": req.ToLat, "lng": req.ToLng},
			"distance_km": haversineKm(req.FromLat, req.FromLng, req.ToLat, req.ToLng),
			"hazards_count": total,
			"by_category": byCat,
		},
	})
}

func keys(m map[int64]int) []int64 {
	out := make([]int64, 0, len(m))
	for k := range m { out = append(out, k) }
	return out
}

func haversineKm(lat1, lng1, lat2, lng2 float64) float64 {
	const R = 6371.0
	dLat := (lat2-lat1) * (math.Pi/180.0)
	dLng := (lng2-lng1) * (math.Pi/180.0)
	a := math.Sin(dLat/2)*math.Sin(dLat/2) + math.Cos(lat1*(math.Pi/180.0))*math.Cos(lat2*(math.Pi/180.0))*math.Sin(dLng/2)*math.Sin(dLng/2)
	c := 2 * math.Atan2(math.Sqrt(a), math.Sqrt(1-a))
	return R*c
}

func distanceToSegmentMeters(latA, lngA, latB, lngB, latP, lngP float64) float64 {
	midLat := ((latA + latB + latP) / 3.0) * (math.Pi / 180.0)
	mPerDegLat := 111_320.0
	mPerDegLng := 111_320.0 * math.Cos(midLat)

	ax, ay := 0.0, 0.0
	bx := (lngB - lngA) * mPerDegLng
	by := (latB - latA) * mPerDegLat
	px := (lngP - lngA) * mPerDegLng
	py := (latP - latA) * mPerDegLat

	ab2 := bx*bx + by*by
	if ab2 == 0 {
		return math.Sqrt(px*px + py*py)
	}
	t := ((px-ax)*(bx-ax) + (py-ay)*(by-ay)) / ab2
	if t < 0 { t = 0 }
	if t > 1 { t = 1 }

	cx := ax + t*(bx-ax)
	cy := ay + t*(by-ay)

	dx := px - cx
	dy := py - cy
	return math.Sqrt(dx*dx + dy*dy)
}
