/*
 * Plain PHP Fiber offload for pdo_duckdb — see php_pdo_duckdb.h.
 *
 * DuckDB's blocking C API is executed on a short-lived worker thread while
 * the calling fiber is suspended via zend_fiber_suspend(). Resuming the
 * fiber waits for the worker to finish and returns its result. No event loop
 * or extension (Swoole/trueasync) is required.
 */

extern "C" {
#include "php.h"
#include "Zend/zend_fibers.h"
#include "Zend/zend_interfaces.h"
#include "php_pdo_duckdb.h"
}
#include <condition_variable>
#include <mutex>
#include <new>
#include <thread>

namespace {

/* Run `fn` on a worker thread while the whole call is serialized by `lock`,
 * or run it inline when not inside a fiber. Mirrors swoole_run(). */
template <typename Fn>
void pdo_duckdb_fiber_run(void *lock, Fn &&fn)
{
	/* Never suspend a fiber that is being destroyed or already has an
	 * exception pending; fall through to the synchronous path instead. */
	zend_fiber *fiber = EG(active_fiber);
	if (fiber != NULL && !(fiber->flags & ZEND_FIBER_FLAG_DESTROYED) && EG(exception) == NULL && !zend_fiber_switch_blocked()) {
		struct {
			std::mutex mutex;
			std::condition_variable cv;
			bool done = false;
			std::thread thread;
		} job;

		try {
			job.thread = std::thread([&]() {
				static_cast<std::mutex *>(lock)->lock();
				fn();
				static_cast<std::mutex *>(lock)->unlock();
				{
					/* Notify while holding the mutex so the resumed fiber
					 * cannot destroy `job` before this thread is done. */
					std::lock_guard<std::mutex> guard(job.mutex);
					job.done = true;
					job.cv.notify_all();
				}
			});
		} catch (...) {
			/* Thread creation failed: fall back to the synchronous path. */
			job.thread = {};
		}

		if (job.thread.joinable()) {
			/* The fiber waits on `done` instead of joining, so an exited
			 * worker releases its stack even if the fiber is not resumed
			 * immediately. */
			job.thread.detach();

			zval resume_value;
			ZVAL_UNDEF(&resume_value);
#if PHP_VERSION_ID >= 80400
			zend_fiber_suspend(fiber, NULL, &resume_value);
#else
			/* zend_fiber_suspend() is not exported before PHP 8.4. */
			zend_call_method_with_0_params(&fiber->std, zend_ce_fiber, NULL, "suspend", &resume_value);
#endif
			if (!Z_ISUNDEF(resume_value)) {
				zval_ptr_dtor(&resume_value);
			}
			std::unique_lock<std::mutex> lk(job.mutex);
			job.cv.wait(lk, [&job]() {
				return job.done;
			});
			return;
		}
	}

	static_cast<std::mutex *>(lock)->lock();
	fn();
	static_cast<std::mutex *>(lock)->unlock();
}

} // namespace

extern "C" {

void *pdo_duckdb_thread_lock_new(void)
{
	std::mutex *lock = new (std::nothrow) std::mutex;
	return lock;
}

void pdo_duckdb_thread_lock_free(void *lock)
{
	delete static_cast<std::mutex *>(lock);
}

duckdb_state pdo_duckdb_fiber_prepare(void *lock, duckdb_connection connection, const char *query, duckdb_prepared_statement *out_statement)
{
	duckdb_state state = DuckDBError;
	pdo_duckdb_fiber_run(lock, [&]() { state = duckdb_prepare(connection, query, out_statement); });
	return state;
}

duckdb_state pdo_duckdb_fiber_execute_prepared(void *lock, duckdb_connection connection, duckdb_prepared_statement statement, duckdb_result *out_result)
{
	duckdb_state state = DuckDBError;
	pdo_duckdb_fiber_run(lock, [&]() { state = duckdb_execute_prepared(statement, out_result); });
	return state;
}

duckdb_state pdo_duckdb_fiber_execute_prepared_streaming(void *lock, duckdb_connection connection, duckdb_prepared_statement statement, duckdb_result *out_result)
{
	duckdb_state state = DuckDBError;
	pdo_duckdb_fiber_run(lock, [&]() { state = duckdb_execute_prepared_streaming(statement, out_result); });
	return state;
}

duckdb_state pdo_duckdb_fiber_query(void *lock, duckdb_connection connection, const char *query, duckdb_result *out_result)
{
	duckdb_state state = DuckDBError;
	pdo_duckdb_fiber_run(lock, [&]() { state = duckdb_query(connection, query, out_result); });
	return state;
}

duckdb_data_chunk pdo_duckdb_fiber_fetch_chunk(void *lock, duckdb_connection connection, duckdb_result result)
{
	duckdb_data_chunk chunk = NULL;
	pdo_duckdb_fiber_run(lock, [&]() { chunk = duckdb_fetch_chunk(result); });
	return chunk;
}

duckdb_data_chunk pdo_duckdb_fiber_result_get_chunk(void *lock, duckdb_connection connection, duckdb_result result, idx_t chunk_index)
{
	static_cast<std::mutex *>(lock)->lock();
	duckdb_data_chunk chunk = duckdb_result_get_chunk(result, chunk_index);
	static_cast<std::mutex *>(lock)->unlock();
	return chunk;
}

} // extern "C"
