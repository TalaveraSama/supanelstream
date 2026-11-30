// Package token implements short-lived, signed stream grants for the data plane.
//
// A grant is base64url(JSON claims) + "." + base64url(HMAC-SHA256). It is not a
// general-purpose JWT: the data plane only needs a small, auditable claim set.
package token

import (
	"crypto/hmac"
	"crypto/sha256"
	"crypto/subtle"
	"encoding/base64"
	"encoding/json"
	"errors"
	"strings"
	"time"
)

var (
	ErrMalformed = errors.New("malformed token")
	ErrSignature = errors.New("invalid token signature")
	ErrExpired   = errors.New("token expired")
)

// Claims is the complete grant payload.
type Claims struct {
	StreamID  string `json:"stream_id"`
	LineID    string `json:"line_id"`
	SessionID string `json:"session_id"`
	URL       string `json:"url"`
	Scope     string `json:"scope"`
	ExpiresAt int64  `json:"exp"`
}

type Signer struct {
	secret []byte
	ttl    time.Duration
	now    func() time.Time
}

func NewSigner(secret string, ttl time.Duration) (*Signer, error) {
	if len(secret) < 16 {
		return nil, errors.New("hmac secret must be at least 16 bytes")
	}
	if ttl <= 0 {
		return nil, errors.New("grant ttl must be positive")
	}

	return &Signer{secret: []byte(secret), ttl: ttl, now: time.Now}, nil
}

// Issue signs claims. If ExpiresAt is zero, the signer TTL is applied.
func (s *Signer) Issue(claims Claims) (string, error) {
	if claims.StreamID == "" || claims.LineID == "" || claims.URL == "" {
		return "", errors.New("stream_id, line_id and url are required")
	}
	if claims.ExpiresAt == 0 {
		claims.ExpiresAt = s.now().Add(s.ttl).Unix()
	}
	if claims.Scope == "" {
		claims.Scope = "stream:read"
	}

	payload, err := json.Marshal(claims)
	if err != nil {
		return "", err
	}

	body := base64.RawURLEncoding.EncodeToString(payload)
	return body + "." + s.sign(body), nil
}

func (s *Signer) Verify(raw string) (Claims, error) {
	parts := strings.Split(raw, ".")
	if len(parts) != 2 {
		return Claims{}, ErrMalformed
	}

	expected := s.sign(parts[0])
	if subtle.ConstantTimeCompare([]byte(expected), []byte(parts[1])) != 1 {
		return Claims{}, ErrSignature
	}

	payload, err := base64.RawURLEncoding.DecodeString(parts[0])
	if err != nil {
		return Claims{}, ErrMalformed
	}

	var claims Claims
	if err := json.Unmarshal(payload, &claims); err != nil {
		return Claims{}, ErrMalformed
	}
	if claims.URL == "" || claims.StreamID == "" {
		return Claims{}, ErrMalformed
	}
	if claims.ExpiresAt <= s.now().Unix() {
		return Claims{}, ErrExpired
	}

	return claims, nil
}

func (s *Signer) sign(body string) string {
	mac := hmac.New(sha256.New, s.secret)
	mac.Write([]byte(body))
	return base64.RawURLEncoding.EncodeToString(mac.Sum(nil))
}
