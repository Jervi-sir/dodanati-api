package http

import (
	"context"
	"crypto/sha256"
	"encoding/hex"
	"net/http"
	"strings"
	"time"

	"github.com/gin-gonic/gin"
	"github.com/jackc/pgx/v5/pgxpool"
)

const CtxDeviceIDKey = "device_id"
const CtxDeviceUUIDKey = "device_uuid"

func AuthMiddleware(pool *pgxpool.Pool) gin.HandlerFunc {
	return func(c *gin.Context) {
		h := c.GetHeader("Authorization")
		if h == "" || !strings.HasPrefix(strings.ToLower(h), "bearer ") {
			c.JSON(http.StatusUnauthorized, gin.H{"message": "Missing bearer token"})
			c.Abort()
			return
		}
		token := strings.TrimSpace(h[len("Bearer "):])
		if token == "" {
			c.JSON(http.StatusUnauthorized, gin.H{"message": "Invalid bearer token"})
			c.Abort()
			return
		}

		hash := sha256.Sum256([]byte(token))
		ctx, cancel := context.WithTimeout(c.Request.Context(), 2*time.Second)
		defer cancel()

		var deviceID int64
		var deviceUUID string
		err := pool.QueryRow(ctx, `
			SELECT d.id, d.uuid
			FROM device_tokens t
			JOIN devices d ON d.id = t.device_id
			WHERE t.token_hash = decode($1, 'hex')
			  AND t.revoked_at IS NULL
			LIMIT 1
		`, hex.EncodeToString(hash[:])).Scan(&deviceID, &deviceUUID)

		if err != nil {
			c.JSON(http.StatusUnauthorized, gin.H{"message": "Unauthorized"})
			c.Abort()
			return
		}

		// best-effort touch last_used_at
		_, _ = pool.Exec(ctx, `UPDATE device_tokens SET last_used_at = now() WHERE token_hash = decode($1,'hex')`, hex.EncodeToString(hash[:]))

		c.Set(CtxDeviceIDKey, deviceID)
		c.Set(CtxDeviceUUIDKey, deviceUUID)
		c.Next()
	}
}
