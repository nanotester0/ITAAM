# syntax=docker/dockerfile:1.7

# ─────────────────────────────────────────────────────────────────────────────
# ITAAM SPA — Node build → Nginx static serve
#
# The final image contains no Node runtime, no package manager and no source:
# only static assets and Nginx. Nothing in it can execute an attacker's code.
# ─────────────────────────────────────────────────────────────────────────────

# ── Stage 1: Build ───────────────────────────────────────────────────────────
FROM node:22-alpine AS build

WORKDIR /build

COPY package.json package-lock.json ./

# `npm ci` installs exactly the lockfile — a build cannot silently pick up a new
# transitive dependency between the CI scan and the release.
RUN npm ci --no-audit --no-fund

COPY . .

# Type errors must break the build, not reach production.
RUN npm run typecheck && npm run build


# ── Stage 2: Serve ───────────────────────────────────────────────────────────
FROM nginx:1.27-alpine AS runtime

RUN rm -rf /usr/share/nginx/html/* /etc/nginx/conf.d/default.conf

COPY docker/nginx/spa.conf /etc/nginx/conf.d/spa.conf
COPY --from=build /build/dist /usr/share/nginx/html

# Fonts and icons are bundled, never fetched from a CDN: the application must
# work behind a corporate proxy with no outbound internet access.

EXPOSE 8080

HEALTHCHECK --interval=15s --timeout=3s --retries=3 \
  CMD wget --spider -q http://127.0.0.1:8080/ || exit 1

USER nginx

CMD ["nginx", "-g", "daemon off;"]
