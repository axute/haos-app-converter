# Test-Image für die E2E-Tests auf Systemen, auf denen Playwright keinen Browser installieren kann (z. B. Unraid).
# Sonst reicht nativ: npm install && npx playwright install chromium && npm run test:e2e
#
#   docker build -t haos-converter-test:e2e tests/e2e
#   docker run --rm -v "$PWD":/app -w /app haos-converter-test:e2e npm run test:e2e
FROM php:8.5-cli@sha256:e33c9c494e41d56e18c4e9609b98dbdeac68682916cd7d2917582492a6e15618

# Muss zu @playwright/test in package.json passen
ARG PLAYWRIGHT_VERSION=1.65.1
ENV PLAYWRIGHT_BROWSERS_PATH=/ms-playwright

# hadolint ignore=DL3008
RUN apt-get update \
    && apt-get install -y --no-install-recommends libzip-dev nodejs npm \
    && docker-php-ext-install zip \
    && npx --yes "playwright@${PLAYWRIGHT_VERSION}" install --with-deps chromium \
    && npm cache clean --force \
    && rm -rf /var/lib/apt/lists/*
