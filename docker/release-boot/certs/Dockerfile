# Builds a self-contained certificate generator for the production boot
# contract. It is a separate image so the fixture never depends on the host
# having openssl, on Windows or in CI.
FROM alpine:3.25@sha256:69447917796609cfd4bc55d0e4989e311549510ca3c5ee4eb768e25dce5f78bc

RUN apk add --no-cache openssl

COPY --chmod=755 docker/release-boot/certs/generate-certs.sh /usr/local/bin/generate-certs

# Motivo: este generador escribe la clave privada del
# ensayo con permisos 600 y la lee el contenedor de Nginx, que corre como uid
# 101. Bajar aquí de usuario obligaría a compartir uid y el ensayo dejaría de
# representar un reparto real de permisos. No forma parte del despliegue.
# nosemgrep: dockerfile.security.missing-user-entrypoint.missing-user-entrypoint
ENTRYPOINT ["/usr/local/bin/generate-certs"]
