//! # Battle engine for the browser
//!
//! Wraps the OGameX battle engine (`rust/battle_engine_ffi`, the library the server calls over FFI) for
//! WebAssembly, so the combat simulator fights with exactly the same rules as the game.
//!
//! The engine itself is not changed: the input JSON goes in and the output JSON comes out exactly as
//! `RustBattleEngine.php` sends and reads it.
//!
//! ## Interface (all numbers are 32-bit)
//! - `input_buffer(len)`: returns a pointer to a buffer of `len` bytes to write the UTF-8 input JSON to.
//! - `fight(len)`: fights the battle in the input buffer and returns the byte length of the output JSON.
//! - `output_buffer()`: returns a pointer to that output JSON (valid until the next `fight`).
//!
//! ## Randomness
//! The module imports one function, `env.random_fill(ptr, len)`, which must fill `len` bytes at `ptr` with
//! cryptographically secure random bytes (the page uses `crypto.getRandomValues`). It seeds the engine's
//! random number generator through getrandom's custom backend, enabled by
//! `--cfg getrandom_backend="custom"` (see build.sh).
use std::ffi::{c_char, CStr};

extern "C" {
    /// Provided by the JavaScript host: fill `len` bytes at `ptr` with random bytes.
    fn random_fill(ptr: *mut u8, len: usize);
}

/// getrandom 0.3 custom backend: the entropy source of the engine's thread RNG.
#[no_mangle]
unsafe extern "Rust" fn __getrandom_v03_custom(dest: *mut u8, len: usize) -> Result<(), getrandom::Error> {
    random_fill(dest, len);
    Ok(())
}

static mut INPUT: Vec<u8> = Vec::new();
static mut OUTPUT: Vec<u8> = Vec::new();

/// Make room for an input JSON of `len` bytes (plus the closing NUL byte) and return where to write it.
#[no_mangle]
pub extern "C" fn input_buffer(len: usize) -> *mut u8 {
    // The module is single-threaded: each Web Worker has its own instance and memory.
    #[allow(static_mut_refs)]
    unsafe {
        INPUT.clear();
        INPUT.resize(len + 1, 0);
        INPUT.as_mut_ptr()
    }
}

/// Fight the battle whose input JSON (`len` bytes) was written to the input buffer.
///
/// Returns the byte length of the output JSON, which `output_buffer()` points to.
#[no_mangle]
pub extern "C" fn fight(len: usize) -> usize {
    #[allow(static_mut_refs)]
    unsafe {
        // NUL-terminate the input for the engine's C string interface.
        INPUT.truncate(len);
        INPUT.push(0);

        let result = battle_engine_ffi::fight_battle_rounds(INPUT.as_ptr() as *const c_char);
        OUTPUT.clear();
        OUTPUT.extend_from_slice(CStr::from_ptr(result).to_bytes());
        battle_engine_ffi::free_battle_result(result);

        OUTPUT.len()
    }
}

/// Pointer to the output JSON of the last `fight` call.
#[no_mangle]
pub extern "C" fn output_buffer() -> *const u8 {
    #[allow(static_mut_refs)]
    unsafe {
        OUTPUT.as_ptr()
    }
}
