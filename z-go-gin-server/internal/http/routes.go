package http

import (
	"hazards-api/internal/handlers"

	"github.com/gin-gonic/gin"
	"github.com/jackc/pgx/v5/pgxpool"
)

func RegisterRoutes(r *gin.Engine, pool *pgxpool.Pool) {
	v1 := r.Group("/api/v1")

	deviceAuth := handlers.NewDeviceAuthHandler(pool)
	taxonomy := handlers.NewTaxonomyHandler(pool)
	hazards := handlers.NewHazardsHandler(pool)
	hist := handlers.NewHistoriesHandler(pool)
	routeSum := handlers.NewRouteSummaryHandler(pool)

	// no auth
	v1.POST("/device/auth", deviceAuth.Authenticate)
	v1.GET("/taxonomy/road-hazard-categories", taxonomy.RoadHazardCategories)
	v1.POST("/hazards-route-summary", routeSum.Summary)

	// auth required
	auth := v1.Group("")
	auth.Use(AuthMiddleware(pool))

	auth.POST("/hazards", hazards.Store)
	auth.GET("/hazards/nearby", hazards.Nearby)
	auth.GET("/hazards/history", hist.MyHistory)
	auth.GET("/hazards/:hazard", hazards.Show)
	auth.PUT("/hazards/:hazard/rate", hazards.Rate)
	auth.DELETE("/hazards/:hazard", hazards.Delete)
}
