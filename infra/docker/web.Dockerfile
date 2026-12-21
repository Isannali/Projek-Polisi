# Caddy: HTTPS otomatis, header keamanan, dan PHP lewat FastCGI ke container app (PRD bagian 16).
# Aset frontend statis di public/assets, tidak perlu tahap build.
FROM caddy:2-alpine
COPY infra/docker/Caddyfile /etc/caddy/Caddyfile
COPY public /var/www/html/public
