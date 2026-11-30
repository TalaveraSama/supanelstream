package token

import (
	"strings"
	"testing"
	"time"
)

func TestIssueAndVerify(t *testing.T) {
	signer, err := NewSigner("0123456789abcdef0123456789abcdef", time.Minute)
	if err != nil {
		t.Fatal(err)
	}

	raw, err := signer.Issue(Claims{
		StreamID:  "stream-1",
		LineID:    "line-1",
		SessionID: "session-1",
		URL:       "https://origin.example.com/segment.ts",
	})
	if err != nil {
		t.Fatal(err)
	}

	claims, err := signer.Verify(raw)
	if err != nil {
		t.Fatal(err)
	}
	if claims.StreamID != "stream-1" || claims.LineID != "line-1" {
		t.Fatalf("unexpected claims: %+v", claims)
	}
	if claims.Scope != "stream:read" {
		t.Fatalf("unexpected scope: %s", claims.Scope)
	}
}

func TestTamperedTokenFails(t *testing.T) {
	signer, _ := NewSigner("0123456789abcdef0123456789abcdef", time.Minute)
	raw, _ := signer.Issue(Claims{StreamID: "s", LineID: "l", URL: "https://example.com/a.ts"})

	parts := strings.Split(raw, ".")
	parts[0] = strings.Repeat("A", len(parts[0]))

	if _, err := signer.Verify(strings.Join(parts, ".")); err == nil {
		t.Fatal("tampered token was accepted")
	}
}

func TestExpiredTokenFails(t *testing.T) {
	signer, _ := NewSigner("0123456789abcdef0123456789abcdef", time.Minute)
	signer.now = func() time.Time { return time.Unix(1000, 0) }

	raw, _ := signer.Issue(Claims{
		StreamID: "s", LineID: "l", URL: "https://example.com/a.ts",
		ExpiresAt: 1001,
	})
	signer.now = func() time.Time { return time.Unix(1002, 0) }

	if _, err := signer.Verify(raw); err != ErrExpired {
		t.Fatalf("expected ErrExpired, got %v", err)
	}
}
