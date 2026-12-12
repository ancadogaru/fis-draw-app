FROM nginx:1.27-alpine
COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf
RUN mkdir -p /var/www/html/public && printf '' > /var/www/html/public/index.php \
 && chown -R nginx:nginx /var/cache/nginx /var/run /var/log/nginx \
 && sed -i 's/^user/#user/' /etc/nginx/nginx.conf && sed -i 's#/var/run/nginx.pid#/tmp/nginx.pid#' /etc/nginx/nginx.conf
USER nginx
EXPOSE 8080
