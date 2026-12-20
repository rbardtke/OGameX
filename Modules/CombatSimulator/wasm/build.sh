#!/bin/sh
# Build the combat simulator's WebAssembly battle engine from the game's own Rust battle engine
# (rust/battle_engine_ffi) and copy it next to the simulator's scripts.
#
# Needs a Rust toolchain with the wasm32-unknown-unknown target:
#   rustup target add wasm32-unknown-unknown
# The built file is committed, so the game itself never needs Rust for the simulator.
set -e
cd "$(dirname "$0")"

# getrandom's custom backend (the browser's crypto.getRandomValues, see src/lib.rs). Passed here rather than in a
# .cargo/config.toml, which cargo looks up from the working directory and not from the manifest.
RUSTFLAGS='--cfg getrandom_backend="custom"' cargo build --release --target wasm32-unknown-unknown --locked "$@"

cp target/wasm32-unknown-unknown/release/battle_engine_wasm.wasm ../resources/assets/battle_engine.wasm
echo "Built ../resources/assets/battle_engine.wasm ($(wc -c < ../resources/assets/battle_engine.wasm) bytes)"
