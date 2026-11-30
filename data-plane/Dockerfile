# syntax=docker/dockerfile:1
FROM golang:1.24-alpine AS build

WORKDIR /src
COPY go.mod ./
COPY . .
RUN CGO_ENABLED=0 go build -trimpath -ldflags="-s -w" -o /out/gateway ./cmd/gateway

FROM alpine:3.21
RUN addgroup -S app && adduser -S -G app app && mkdir -p /var/cache/fork-panel && chown app:app /var/cache/fork-panel
COPY --from=build /out/gateway /usr/local/bin/gateway
USER app
EXPOSE 8081
ENTRYPOINT ["/usr/local/bin/gateway"]
