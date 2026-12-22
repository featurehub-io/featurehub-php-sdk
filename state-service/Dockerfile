# The FeatureHub packages are built from a commit of the JavaScript SDK, as the Redis store the service needs is not
# released yet (https://github.com/featurehub-io/featurehub-javascript-sdk/pull/286). Once it is, update package.json
# and remove this stage and the npm install of its packages.
FROM node:24-alpine AS sdk
ARG FEATUREHUB_SDK_REF=f77efa9d798c0750e3b21fcd62a5f4cad88687df
RUN apk add --no-cache git && npm install -g pnpm@11
WORKDIR /sdk
RUN git init -q && git fetch -q --depth 1 https://github.com/featurehub-io/featurehub-javascript-sdk.git "$FEATUREHUB_SDK_REF" \
  && git checkout -q FETCH_HEAD
RUN pnpm install --frozen-lockfile --filter 'featurehub-store-redis...' --filter 'featurehub-javascript-node-sdk...'
# one at a time, as each is built on the one before
RUN mkdir /packages && for package in packages/core packages/node plugins/stores/featurehub-store-redis; do \
    (cd "$package" && pnpm run build && pnpm pack --pack-destination /packages) || exit 1; \
  done

FROM node:24-alpine
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --omit=dev
COPY --from=sdk /packages /packages
RUN npm install --no-save --omit=dev /packages/*.tgz
COPY index.js ./
ENV NODE_ENV=production
EXPOSE 8098
USER node
HEALTHCHECK --interval=10s --start-period=10s CMD wget -qO- "http://127.0.0.1:${PORT:-8098}/" || exit 1
CMD ["node", "index.js"]
