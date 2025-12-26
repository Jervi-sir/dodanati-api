package main

import (
	"context"
	"log"
	"net/http"
	"time"

	"github.com/gin-gonic/gin"
	"github.com/jackc/pgx/v5/pgxpool"
)

const DB_DSN = "postgres://jervi:jervi175@127.0.0.1:5432/dodanati?sslmode=disable"

func main() {
	ctx, cancel := context.WithTimeout(context.Background(), 10*time.Second)
	defer cancel()

	pool, err := pgxpool.New(ctx, DB_DSN)
	if err != nil {
		log.Fatal(err)
	}
	defer pool.Close()

	if err := pool.Ping(ctx); err != nil {
		log.Fatal(err)
	}

	r := gin.Default()

	v1 := r.Group("/api/v1")
	{
		v1.GET("/health", func(c *gin.Context) { c.String(200, "ok") })

		// ✅ add these so RN stops getting 404
		v1.GET("/hazards/nearby", func(c *gin.Context) {
			c.JSON(200, gin.H{"mode": "points", "meta": gin.H{}, "data": []any{}})
		})

		v1.GET("/hazards-route-summary", func(c *gin.Context) {
			c.JSON(200, gin.H{"data": gin.H{"hazards_count": 0, "by_category": []any{}}})
		})

		v1.GET("/taxonomy/road-hazard-categories", func(c *gin.Context) {
			c.JSON(200, gin.H{"data": []any{}})
		})

		v1.POST("/device/auth", func(c *gin.Context) {
			c.JSON(201, gin.H{"data": gin.H{"access_token": "dev-token", "token_type": "Bearer"}})
		})
	}

	port := "6067"
	log.Println("Listening on http://localhost:" + port)
	log.Fatal(http.ListenAndServe(":"+port, r))
}
