#!/bin/sh
set -eu
apk add --no-cache curl ca-certificates >/dev/null
base=https://huggingface.co/Qwen/Qwen3-VL-2B-Instruct-GGUF/resolve/main
download() {
    name=$1
    hash=$2
    if [ -f "/models/$name" ] && echo "$hash  /models/$name" | sha256sum -c --status; then return; fi
    curl --fail --location --retry 3 --continue-at - --output "/models/$name.part" "$base/$name"
    echo "$hash  /models/$name.part" | sha256sum -c
    mv "/models/$name.part" "/models/$name"
}
download Qwen3VL-2B-Instruct-Q4_K_M.gguf 089d75c52f4b7ffc56ba998ffc50aae89fcafc755f9e7208aacca281dca6c2ae
download mmproj-Qwen3VL-2B-Instruct-F16.gguf c3d5afbef5287953acd57b4043d2269456e5761a4eaccb3b71b062996970aea5
