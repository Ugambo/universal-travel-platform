# syntax=docker/dockerfile:1
# Builds the SPA and serves it with nginx, which also forwards /api, /sanctum
# and /storage to Laravel. The browser's Host header is passed through so the
# API resolves the agency from the domain.
FROM node:22-alpine AS build
WORKDIR /app
COPY frontend/package.json frontend/package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY frontend/ ./
# Release id sent with browser error reports (docs/operations.md, Error tracking).
ARG APP_VERSION=
ENV VITE_APP_VERSION=$APP_VERSION
RUN npm run build

FROM nginx:1.31-alpine
COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf
COPY docker/nginx/security-headers.conf /etc/nginx/snippets/security-headers.conf
COPY docker/nginx/laravel-fastcgi.conf /etc/nginx/snippets/laravel-fastcgi.conf
COPY --from=build /app/dist /usr/share/nginx/html
EXPOSE 80
