#!/bin/sh
# Self-signed TLS certificate for local HTTPS. Runs on every "docker compose up",
# but creates the files only once; delete docker/nginx/certs/* to get a new certificate.
set -eu

CERT=/certs/localhost.crt
KEY=/certs/localhost.key
# Extra names for other devices on the LAN, e.g. CERT_EXTRA_SAN=IP:192.168.1.6 in .env.
SAN="DNS:localhost,IP:127.0.0.1${CERT_EXTRA_SAN:+,$CERT_EXTRA_SAN}"

if [ -s "$CERT" ] && [ -s "$KEY" ]; then
    echo "TLS certificate already exists."
    exit 0
fi

openssl req -x509 -newkey rsa:2048 -nodes -days 365 -sha256 \
    -subj "/CN=localhost" \
    -addext "subjectAltName=$SAN" \
    -keyout "$KEY" -out "$CERT"

echo "Created a self-signed TLS certificate for $SAN (valid for 365 days)."
