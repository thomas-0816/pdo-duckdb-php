/*
 * Swoole interop for pdo_duckdb — see php_pdo_duckdb.h for the rationale.
 *
 * All Swoole entry points are referenced as weak declarations, so there is no
 * link-time dependency on Swoole and no symbol name is hardcoded in the source
 * (the compiler emits the Itanium-mangled name for the C++ async entry). Weak
 * references bind at load time, so Swoole must be loaded before this extension
 * for the async dispatch to be available; otherwise the calls run
 * synchronously.
 */

#include "php.h"
#include "php_pdo_duckdb.h"
#include <functional>
#include <mutex>
#include <new>

#if defined(__GNUC__) || defined(__clang__)
    /* Weak declarations of the Swoole entry points. Weak references bind at
     * load time: if Swoole is loaded before this extension they resolve, and
     * stay NULL otherwise. */
    extern "C" {
        __attribute__((weak)) uint8_t swoole_coroutine_is_in(void);
    }

    /* The C++ symbol Swoole exports, declared weakly so the compiler generates
    * the mangled name — no hardcoded symbol string in the source. */
    namespace swoole {
        namespace coroutine {
            __attribute__((weak)) bool async(const std::function<void()> &fn);
        }
    } // namespace swoole
#endif

namespace {

/* Run `fn` on Swoole's async thread pool while yielding the current coroutine,
 * or synchronously when Swoole is not available / not inside a coroutine.
 * `lock` is the connection mutex shared with the Fiber path and must be
 * held whenever DuckDB is used on the connection. Callers must not enter here
 * with an active PHP Fiber. On MSVC Swoole support is compiled out entirely,
 * so run inline. */
void swoole_run(void *lock, const std::function<void()> &fn)
{
	std::mutex *thread_mutex = static_cast<std::mutex *>(lock);

#if defined(__GNUC__) || defined(__clang__)
    if (swoole_coroutine_is_in == NULL || swoole_coroutine_is_in() == 0) {
		thread_mutex->lock();
        fn();
		thread_mutex->unlock();
        return;
    }

    if (swoole::coroutine::async != NULL) {
		/* Lock the connection mutex on the worker itself so the Fiber path can
		 * wait on it without depending on this coroutine being resumed. */
		swoole::coroutine::async([&]() {
			thread_mutex->lock();
			fn();
			thread_mutex->unlock();
		});
    } else {
        /* Async entry point missing (e.g. Swoole loaded after this extension);
         * fall back to a synchronous call. */
		thread_mutex->lock();
        fn();
		thread_mutex->unlock();
    }
#else
	thread_mutex->lock();
    fn();
	thread_mutex->unlock();
#endif
}

} // namespace

extern "C" {

/* Whether the Swoole runtime is present (i.e. its symbols resolved at load
 * time). Used by PHP_MINFO(). */
int pdo_duckdb_swoole_loaded(void)
{
#if defined(__GNUC__) || defined(__clang__)
    return swoole_coroutine_is_in != NULL;
#else
    return 0;
#endif
}

duckdb_state pdo_duckdb_swoole_get_or_create_from_cache(void *lock, duckdb_instance_cache instance_cache, const char *path, duckdb_database *out_database, duckdb_config config, char **out_error)
{
    duckdb_state state = DuckDBError;
    swoole_run(lock, [&]() { state = duckdb_get_or_create_from_cache(instance_cache, path, out_database, config, out_error); });
    return state;
}

duckdb_state pdo_duckdb_swoole_connect(void *lock, duckdb_database database, duckdb_connection *out_connection)
{
    duckdb_state state = DuckDBError;
    swoole_run(lock, [&]() { state = duckdb_connect(database, out_connection); });
    return state;
}

duckdb_state pdo_duckdb_swoole_prepare(void *lock, duckdb_connection connection, const char *query, duckdb_prepared_statement *out_statement)
{
    duckdb_state state = DuckDBError;
    swoole_run(lock, [&]() { state = duckdb_prepare(connection, query, out_statement); });
    return state;
}

duckdb_state pdo_duckdb_swoole_execute_prepared(void *lock, duckdb_connection connection, duckdb_prepared_statement statement, duckdb_result *out_result)
{
    duckdb_state state = DuckDBError;
    swoole_run(lock, [&]() { state = duckdb_execute_prepared(statement, out_result); });
    return state;
}

duckdb_state pdo_duckdb_swoole_execute_prepared_streaming(void *lock, duckdb_connection connection, duckdb_prepared_statement statement, duckdb_result *out_result)
{
    duckdb_state state = DuckDBError;
    swoole_run(lock, [&]() { state = duckdb_execute_prepared_streaming(statement, out_result); });
    return state;
}

duckdb_state pdo_duckdb_swoole_query(void *lock, duckdb_connection connection, const char *query, duckdb_result *out_result)
{
    duckdb_state state = DuckDBError;
    swoole_run(lock, [&]() { state = duckdb_query(connection, query, out_result); });
    return state;
}

duckdb_data_chunk pdo_duckdb_swoole_fetch_chunk(void *lock, duckdb_connection connection, duckdb_result result)
{
    duckdb_data_chunk chunk = NULL;
    swoole_run(lock, [&]() { chunk = duckdb_fetch_chunk(result); });
    return chunk;
}

duckdb_data_chunk pdo_duckdb_swoole_result_get_chunk(void *lock, duckdb_connection connection, duckdb_result result, idx_t chunk_index)
{
    duckdb_data_chunk chunk = NULL;
    swoole_run(lock, [&]() { chunk = duckdb_result_get_chunk(result, chunk_index); });
    return chunk;
}

} // extern "C"
