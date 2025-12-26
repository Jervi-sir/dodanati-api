package handlers

import (
	"context"
	"net/http"
	"strings"
	"time"

	"github.com/gin-gonic/gin"
	"github.com/jackc/pgx/v5/pgxpool"
)

type TaxonomyHandler struct {
	Pool *pgxpool.Pool
}

func NewTaxonomyHandler(pool *pgxpool.Pool) *TaxonomyHandler {
	return &TaxonomyHandler{Pool: pool}
}

func (h *TaxonomyHandler) RoadHazardCategories(c *gin.Context) {
	lang := c.DefaultQuery("lang", "en")
	if lang != "en" && lang != "fr" && lang != "ar" {
		lang = "en"
	}
	activeOnly := c.DefaultQuery("active_only", "true") != "false"

	fieldsQ := c.Query("fields")
	fields := []string{"id", "slug", "label", "icon"}
	if fieldsQ != "" {
		fields = strings.Split(fieldsQ, ",")
		for i := range fields {
			fields[i] = strings.TrimSpace(fields[i])
		}
	}

	labelCol := "name_en"
	if lang == "fr" {
		labelCol = "name_fr"
	} else if lang == "ar" {
		labelCol = "name_ar"
	}

	ctx, cancel := context.WithTimeout(c.Request.Context(), 3*time.Second)
	defer cancel()

	sql := `
		SELECT id, slug, icon, name_en, name_fr, name_ar, ` + labelCol + `
		FROM road_hazard_categories
	`
	if activeOnly {
		sql += ` WHERE is_active = true`
	}
	sql += ` ORDER BY name_en`

	rows, err := h.Pool.Query(ctx, sql)
	if err != nil {
		c.JSON(http.StatusInternalServerError, gin.H{"message": "db error", "error": err.Error()})
		return
	}
	defer rows.Close()

	out := make([]gin.H, 0, 16)
	for rows.Next() {
		var id int64
		var slug string
		var icon *string
		var en, fr, ar string
		var label string
		_ = rows.Scan(&id, &slug, &icon, &en, &fr, &ar, &label)

		item := gin.H{}
		for _, f := range fields {
			switch f {
			case "id":
				item["id"] = id
			case "slug":
				item["slug"] = slug
			case "label":
				item["label"] = label
			case "icon":
				item["icon"] = icon
			case "raw_names":
				item["names"] = gin.H{"en": en, "fr": fr, "ar": ar}
			}
		}
		out = append(out, item)
	}

	c.JSON(http.StatusOK, gin.H{
		"data": out,
		"meta": gin.H{
			"lang":        lang,
			"active_only": activeOnly,
			"fields":      fields,
		},
	})
}
