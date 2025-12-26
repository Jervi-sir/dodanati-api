package handlers

import (
	"context"
	"crypto/rand"
	"crypto/sha256"
	"encoding/base64"
	"encoding/hex"
	"net/http"
	"time"

	"hazards-api/internal/types"

	"github.com/gin-gonic/gin"
	"github.com/jackc/pgx/v5/pgxpool"
)

type DeviceAuthHandler struct {
	Pool *pgxpool.Pool
}

func NewDeviceAuthHandler(pool *pgxpool.Pool) *DeviceAuthHandler {
	return &DeviceAuthHandler{Pool: pool}
}

func (h *DeviceAuthHandler) Authenticate(c *gin.Context) {
	var req types.DeviceAuthRequest
	if err := c.ShouldBindJSON(&req); err != nil {
		c.JSON(http.StatusBadRequest, gin.H{"message": err.Error()})
		return
	}

	ctx, cancel := context.WithTimeout(c.Request.Context(), 4*time.Second)
	defer cancel()

	// Upsert device by uuid
	var deviceID int64
	err := h.Pool.QueryRow(ctx, `
		INSERT INTO devices (uuid, platform, app_version, device_model, os_version, locale, push_token, push_token_synced_at, last_seen_at, extra_data, updated_at)
		VALUES ($1,$2,$3,$4,$5,$6,$7, CASE WHEN $7 IS NULL THEN NULL ELSE now() END, now(), $8, now())
		ON CONFLICT (uuid) DO UPDATE SET
			platform = COALESCE(EXCLUDED.platform, devices.platform),
			app_version = COALESCE(EXCLUDED.app_version, devices.app_version),
			device_model = COALESCE(EXCLUDED.device_model, devices.device_model),
			os_version = COALESCE(EXCLUDED.os_version, devices.os_version),
			locale = COALESCE(EXCLUDED.locale, devices.locale),
			push_token = COALESCE(EXCLUDED.push_token, devices.push_token),
			push_token_synced_at = CASE WHEN EXCLUDED.push_token IS NULL THEN devices.push_token_synced_at ELSE now() END,
			last_seen_at = now(),
			extra_data = COALESCE(EXCLUDED.extra_data, devices.extra_data),
			updated_at = now()
		RETURNING id
	`, req.DeviceUUID, req.Platform, req.AppVersion, req.DeviceModel, req.OSVersion, req.Locale, req.PushToken, req.ExtraData).Scan(&deviceID)

	if err != nil {
		c.JSON(http.StatusInternalServerError, gin.H{"message": "db error", "error": err.Error()})
		return
	}

	// Create token
	raw := make([]byte, 32)
	_, _ = rand.Read(raw)
	token := base64.RawURLEncoding.EncodeToString(raw)

	sum := sha256.Sum256([]byte(token))

	_, err = h.Pool.Exec(ctx, `
		INSERT INTO device_tokens (device_id, token_hash)
		VALUES ($1, decode($2,'hex'))
	`, deviceID, hex.EncodeToString(sum[:]))

	if err != nil {
		c.JSON(http.StatusInternalServerError, gin.H{"message": "token error", "error": err.Error()})
		return
	}

	c.JSON(http.StatusCreated, gin.H{
		"data": gin.H{
			"access_token": token,
			"token_type":   "Bearer",
			"device": gin.H{
				"id":   deviceID,
				"uuid": req.DeviceUUID,
			},
		},
	})
}
