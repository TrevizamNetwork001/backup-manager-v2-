FROM debian:trixie-slim

ARG MEGACMD_VERSION=2.8.1-2.1
ARG MEGACMD_SHA256=48ff57bafa385fd755f2a18e38263af960fb2ef75ef7ad6865c4879623d9be9a

RUN apt-get update && DEBIAN_FRONTEND=noninteractive apt-get upgrade -y --no-install-recommends \
    && DEBIAN_FRONTEND=noninteractive apt-get install -y --no-install-recommends \
        ca-certificates curl python3 \
    && curl -fsSL --retry 3 --max-time 120 \
        "https://mega.nz/linux/repo/Debian_13/amd64/megacmd_${MEGACMD_VERSION}_amd64.deb" \
        -o /tmp/megacmd.deb \
    && echo "${MEGACMD_SHA256}  /tmp/megacmd.deb" | sha256sum -c - \
    && DEBIAN_FRONTEND=noninteractive apt-get install -y --no-install-recommends /tmp/megacmd.deb \
    && rm -f /tmp/megacmd.deb \
    && rm -rf /var/lib/apt/lists/*

COPY docker/mega/bridge.py /usr/local/bin/mega-bridge
USER www-data:www-data
ENV HOME=/data/mega-state
CMD ["python3", "/usr/local/bin/mega-bridge"]
