# Stage 1: build the Vue apps: the online SPA and the single-file offline app.
FROM node:22-alpine AS frontend
WORKDIR /src
RUN corepack enable
COPY frontend/package.json frontend/pnpm-workspace.yaml frontend/pnpm-lock.yaml ./
COPY frontend/packages/draw-core/package.json packages/draw-core/
COPY frontend/packages/ui/package.json packages/ui/
COPY frontend/apps/online/package.json apps/online/
COPY frontend/apps/offline/package.json apps/offline/
RUN pnpm install --frozen-lockfile
COPY frontend/ ./
COPY spec/ /spec/
COPY api/database/fixtures/rule-sets/ /api/database/fixtures/rule-sets/
RUN pnpm --filter @fis-draw/draw-core test && pnpm --filter @fis-draw/ui test && pnpm --filter @fis-draw/offline test \
 && pnpm --filter @fis-draw/online build && pnpm --filter @fis-draw/offline build

# Stage 2: nginx serves the SPA at /app/ and passes everything else to Laravel.
FROM nginx:1.27-alpine
COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf
COPY --from=frontend /src/apps/online/dist /var/www/app
COPY --from=frontend /src/apps/offline/dist /var/www/offline
RUN mkdir -p /var/www/html/public && printf '' > /var/www/html/public/index.php \
 && chown -R nginx:nginx /var/cache/nginx /var/run /var/log/nginx \
 && sed -i 's/^user/#user/' /etc/nginx/nginx.conf && sed -i -E 's#(/var)?/run/nginx.pid#/tmp/nginx.pid#' /etc/nginx/nginx.conf && grep -q /tmp/nginx.pid /etc/nginx/nginx.conf
USER nginx
EXPOSE 8080
