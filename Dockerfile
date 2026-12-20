# syntax=docker/dockerfile:1

# ── Builder: SSG stage lives ONLY here, so the runtime is stack-agnostic ──
# glibc (not alpine/musl) so pagefind's prebuilt binary installs cleanly.
FROM node:25-slim@sha256:81db02c4b671288a03915da9534dbd54f96d0e7c24d80ccc54f5b36b2e684370 AS builder
RUN corepack enable
WORKDIR /app

COPY package.json pnpm-lock.yaml ./
RUN pnpm install --frozen-lockfile

COPY . .
# Loader raw-fetches each package README + composer.json from GitHub (no sibling
# clones in the image), then astro build + pagefind emit the static site.
RUN pnpm build

# ── Runtime: tiny static server, no Node ──
FROM caddy:2-alpine@sha256:003a97808e781aa9f7e75cc2f43d34d461099031faf5e20faefb9f61126836f0
COPY Caddyfile /etc/caddy/Caddyfile
COPY --from=builder /app/dist /srv
