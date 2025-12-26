package types

type DeviceAuthRequest struct {
	DeviceUUID  string                 `json:"device_uuid" binding:"required,max=191"`
	Platform    *string                `json:"platform"`
	AppVersion  *string                `json:"app_version"`
	DeviceModel *string                `json:"device_model"`
	OSVersion   *string                `json:"os_version"`
	Locale      *string                `json:"locale"`
	PushToken   *string                `json:"push_token"`
	ExtraData   map[string]any         `json:"extra_data"`
}

type HazardStoreRequest struct {
	DeviceUUID            string   `json:"device_uuid" binding:"required,max=191"`
	RoadHazardCategoryID  int64    `json:"road_hazard_category_id" binding:"required"`
	Severity              *int     `json:"severity"`
	Note                  *string  `json:"note"`
	Lat                   float64  `json:"lat" binding:"required"`
	Lng                   float64  `json:"lng" binding:"required"`

	Platform    *string `json:"platform"`
	AppVersion  *string `json:"app_version"`
	DeviceModel *string `json:"device_model"`
	OSVersion   *string `json:"os_version"`
	Locale      *string `json:"locale"`
	PushToken   *string `json:"push_token"`
}

type HazardNearbyQuery struct {
	Lat      float64 `form:"lat" binding:"required"`
	Lng      float64 `form:"lng" binding:"required"`
	RadiusKm float64 `form:"radius_km"`
	Zoom     int     `form:"zoom"`
	Mode     string  `form:"mode"`
	Limit    int     `form:"limit"`
}
