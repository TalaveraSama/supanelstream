package main

import (
	"context"
	"errors"
	"log/slog"
	"net/http"
	"os"
	"os/signal"
	"strconv"
	"strings"
	"syscall"
	"time"

	"github.com/TalaveraSama/fork-panel-core/data-plane/internal/cache"
	"github.com/TalaveraSama/fork-panel-core/data-plane/internal/httpapi"
	"github.com/TalaveraSama/fork-panel-core/data-plane/internal/token"
)

func main() {
	logger := slog.New(slog.NewJSONHandler(os.Stdout, nil))
	slog.SetDefault(logger)

	secret := os.Getenv("GATEWAY_HMAC_SECRET")
	if len(secret) < 16 {
		logger.Error("GATEWAY_HMAC_SECRET must be at least 16 bytes")
		os.Exit(1)
	}

	addr := env("GATEWAY_ADDR", ":8081")
	cacheDir := env("GATEWAY_CACHE_DIR", "/var/cache/fork-panel")
	ttl := time.Duration(envInt("GATEWAY_CACHE_TTL_SECONDS", 900)) * time.Second
	maxBytes := int64(envInt("GATEWAY_MAX_SEGMENT_BYTES", 32<<20))

	hosts := splitCSV(os.Getenv("GATEWAY_ALLOWED_HOSTS"))
	if len(hosts) == 0 {
		logger.Error("GATEWAY_ALLOWED_HOSTS is required (comma separated)")
		os.Exit(1)
	}

	signer, err := token.NewSigner(secret, 5*time.Minute)
	if err != nil {
		logger.Error("signer", "error", err)
		os.Exit(1)
	}

	mediaCache, err := cache.New(cache.Options{
		Dir:          cacheDir,
		TTL:          ttl,
		MaxBytes:     maxBytes,
		AllowedHosts: hosts,
	})
	if err != nil {
		logger.Error("cache", "error", err)
		os.Exit(1)
	}

	gateway := httpapi.New(signer, mediaCache)
	if controlPlane := os.Getenv("CONTROL_PLANE_URL"); controlPlane != "" {
		gateway.SetControlPlane(controlPlane)
		logger.Info("session heartbeats enabled", "control_plane", controlPlane)
	}
	if offlineFile := os.Getenv("GATEWAY_OFFLINE_FILE"); offlineFile != "" {
		gateway.SetOfflineFile(offlineFile)
		logger.Info("offline fallback enabled", "file", offlineFile)
	}

	server := &http.Server{
		Addr:              addr,
		Handler:           gateway.Handler(),
		ReadHeaderTimeout: 5 * time.Second,
		ReadTimeout:       15 * time.Second,
		WriteTimeout:      60 * time.Second,
		IdleTimeout:       90 * time.Second,
	}

	ctx, stop := signal.NotifyContext(context.Background(), syscall.SIGINT, syscall.SIGTERM)
	defer stop()

	go func() {
		logger.Info("data-plane listening", "addr", addr)
		if err := server.ListenAndServe(); err != nil && !errors.Is(err, http.ErrServerClosed) {
			logger.Error("listen", "error", err)
			os.Exit(1)
		}
	}()

	<-ctx.Done()
	shutdownCtx, cancel := context.WithTimeout(context.Background(), 20*time.Second)
	defer cancel()
	if err := server.Shutdown(shutdownCtx); err != nil {
		logger.Error("shutdown", "error", err)
	}
}

func env(key, fallback string) string {
	if value := os.Getenv(key); value != "" {
		return value
	}
	return fallback
}

func envInt(key string, fallback int) int {
	value := os.Getenv(key)
	if value == "" {
		return fallback
	}
	parsed, err := strconv.Atoi(value)
	if err != nil || parsed <= 0 {
		return fallback
	}
	return parsed
}

func splitCSV(value string) []string {
	var out []string
	for _, part := range strings.Split(value, ",") {
		if part = strings.TrimSpace(part); part != "" {
			out = append(out, part)
		}
	}
	return out
}
