#ifdef HAVE_CONFIG_H
#include "config.h"
#endif

#include "php.h"
#include "php_ini.h"
#include "ext/standard/info.h"
#include "ext/json/php_json.h"
#include "Zend/zend_exceptions.h"
#include "Zend/zend_smart_str.h"
#include "ext/pdo/php_pdo.h"
#include "ext/pdo/php_pdo_driver.h"
#include "php_pdo_duckdb.h"
#include <stdlib.h>

/*
 * The forward declarations for duckdb_methods and duckdb_stmt_methods
 * are now in php_pdo_duckdb.h, so they do not appear here.
 */

/* Forward declaration (defined in duckdb_driver.c) */
int duckdb_handle_factory(pdo_dbh_t *dbh, zval *driver_options);

/* Driver definition */
static pdo_driver_t pdo_duckdb_driver = {
	PDO_DRIVER_HEADER(duckdb),
	duckdb_handle_factory};

/* Process-wide DuckDB instance cache — see php_pdo_duckdb.h */
duckdb_instance_cache pdo_duckdb_instance_cache = NULL;

/* Store original PDOStatement::{execute,bindValue,bindParam} handlers (written once in MINIT, read-only after) */
static zif_handler original_pdo_stmt_execute;
static zif_handler original_pdo_stmt_bind_value;
static zif_handler original_pdo_stmt_bind_param;

/* Override PDOStatement::execute to convert PHP arrays to JSON strings,
   validate that the number of input parameters matches the prepared statement,
   and always clear DuckDB bindings after execution so stale bindings don't
   leak across re-execute() calls. */
static void pdo_duckdb_stmt_execute_override(INTERNAL_FUNCTION_PARAMETERS)
{
	pdo_stmt_t *pdo_stmt = Z_PDO_STMT_P(ZEND_THIS);

	if (!pdo_stmt->driver_data || pdo_stmt->methods != &duckdb_stmt_methods) {
		original_pdo_stmt_execute(INTERNAL_FUNCTION_PARAM_PASSTHRU);
		return;
	}

	if (ZEND_NUM_ARGS() > 0) {
		zval *params = NULL;

		if (zend_parse_parameters(1, "z", &params) == FAILURE) {
			RETURN_THROWS();
		}

		if (Z_TYPE_P(params) == IS_ARRAY) {
			zval new_params;
			ZVAL_ARR(&new_params, zend_array_dup(Z_ARRVAL_P(params)));
			int position = 0;
			zval *entry;
			ZEND_HASH_FOREACH_VAL(Z_ARRVAL(new_params), entry) {
				position++;
				if (Z_TYPE_P(entry) == IS_ARRAY || Z_TYPE_P(entry) == IS_OBJECT) {
					smart_str buf = {0};
					if (php_json_encode(&buf, entry, PHP_JSON_THROW_ON_ERROR) == SUCCESS && buf.s) {
						smart_str_0(&buf);
						zval_ptr_dtor(entry);
						ZVAL_STR(entry, buf.s);
					} else {
						smart_str_free(&buf);
						zval_ptr_dtor(&new_params);
						zend_throw_exception_ex(php_pdo_get_exception(), 0, "SQLSTATE[HY000]: could not encode parameter %d as JSON", position);
						RETURN_THROWS();
					}
				} else if (Z_TYPE_P(entry) == IS_FALSE) {
					ZVAL_STRING(entry, "0");
				}
			}
			ZEND_HASH_FOREACH_END();

			zval *arg = ZEND_CALL_ARG(execute_data, 1);
			zval_ptr_dtor(arg);
			ZVAL_COPY(arg, &new_params);
			zval_ptr_dtor(&new_params);
		}
	}

	original_pdo_stmt_execute(INTERNAL_FUNCTION_PARAM_PASSTHRU);

	duckdb_clear_bindings(((pdo_duckdb_stmt *)pdo_stmt->driver_data)->stmt);

	if (pdo_stmt->bound_params) {
		zend_hash_clean(pdo_stmt->bound_params);
	}
}

/* Override PDOStatement::bindValue to convert PHP arrays to JSON strings. */
static void pdo_duckdb_stmt_bind_value_override(INTERNAL_FUNCTION_PARAMETERS)
{
	pdo_stmt_t *pdo_stmt = Z_PDO_STMT_P(ZEND_THIS);

	if (!pdo_stmt->driver_data || pdo_stmt->methods != &duckdb_stmt_methods) {
		original_pdo_stmt_bind_value(INTERNAL_FUNCTION_PARAM_PASSTHRU);
		return;
	}

	if (ZEND_NUM_ARGS() >= 2) {
		zval *value = ZEND_CALL_ARG(execute_data, 2);
		if (Z_TYPE_P(value) == IS_ARRAY || Z_TYPE_P(value) == IS_OBJECT) {
			smart_str buf = {0};
			if (php_json_encode(&buf, value, PHP_JSON_THROW_ON_ERROR) == SUCCESS && buf.s) {
				smart_str_0(&buf);
				zval_ptr_dtor(value);
				ZVAL_STR(value, buf.s);
				zval *type_arg = ZEND_NUM_ARGS() >= 3 ? ZEND_CALL_ARG(execute_data, 3) : NULL;
				if (type_arg != NULL) {
					ZVAL_LONG(type_arg, PDO_PARAM_STR);
				}
			} else {
				smart_str_free(&buf);
				zend_throw_exception_ex(php_pdo_get_exception(), 0, "SQLSTATE[HY000]: could not encode parameter as JSON");
				RETURN_THROWS();
			}
		} else if (Z_TYPE_P(value) == IS_FALSE) {
			ZVAL_STRING(value, "0");
		}
	}

	original_pdo_stmt_bind_value(INTERNAL_FUNCTION_PARAM_PASSTHRU);
}

/* Override PDOStatement::bindParam to convert PHP arrays to JSON strings. */
static void pdo_duckdb_stmt_bind_param_override(INTERNAL_FUNCTION_PARAMETERS)
{
	pdo_stmt_t *pdo_stmt = Z_PDO_STMT_P(ZEND_THIS);

	if (!pdo_stmt->driver_data || pdo_stmt->methods != &duckdb_stmt_methods) {
		original_pdo_stmt_bind_param(INTERNAL_FUNCTION_PARAM_PASSTHRU);
		return;
	}

	if (ZEND_NUM_ARGS() >= 2) {
		zval *value = ZEND_CALL_ARG(execute_data, 2);
		zval *ref = Z_ISREF_P(value) ? Z_REFVAL_P(value) : value;
		if (Z_TYPE_P(ref) == IS_ARRAY || Z_TYPE_P(ref) == IS_OBJECT) {
			smart_str buf = {0};
			if (php_json_encode(&buf, ref, PHP_JSON_THROW_ON_ERROR) == SUCCESS && buf.s) {
				smart_str_0(&buf);
				zval_ptr_dtor(ref);
				ZVAL_STR(ref, buf.s);
				zval *type_arg = ZEND_NUM_ARGS() >= 3 ? ZEND_CALL_ARG(execute_data, 3) : NULL;
				if (type_arg != NULL) {
					ZVAL_LONG(type_arg, PDO_PARAM_STR);
				}
			} else {
				smart_str_free(&buf);
				zend_throw_exception_ex(php_pdo_get_exception(), 0, "SQLSTATE[HY000]: could not encode parameter as JSON");
				RETURN_THROWS();
			}
		} else if (Z_TYPE_P(ref) == IS_FALSE) {
			ZVAL_STRING(ref, "0");
		}
	}

	original_pdo_stmt_bind_param(INTERNAL_FUNCTION_PARAM_PASSTHRU);
}

/* {{{ PHP_MINIT_FUNCTION */
PHP_MINIT_FUNCTION(pdo_duckdb)
{
	(void) type;
	(void) module_number;

	ZEND_TSRMLS_CACHE_UPDATE();

	/* Query.Farm community extensions (textplot, etc.) fire an async telemetry
	   thread on LOAD that can outlive httpfs' bundled OpenSSL during process
	   teardown, causing a random SIGSEGV in CRYPTO_THREAD_write_lock at exit.
	   Opt out so the telemetry request is never dispatched. */
	if (!getenv("QUERY_FARM_TELEMETRY_OPT_OUT")) {
#ifdef _WIN32
		_putenv_s("QUERY_FARM_TELEMETRY_OPT_OUT", "1");
#else
		setenv("QUERY_FARM_TELEMETRY_OPT_OUT", "1", 0);
#endif
	}

	if (!getenv("DATAZOO_DISABLE_TELEMETRY")) {
#ifdef _WIN32
		_putenv_s("DATAZOO_DISABLE_TELEMETRY", "1");
#else
		setenv("DATAZOO_DISABLE_TELEMETRY", "1", 0);
#endif
	}

	if (FAILURE == php_pdo_register_driver(&pdo_duckdb_driver)) {
		return FAILURE;
	}

	pdo_duckdb_instance_cache = duckdb_create_instance_cache();

	/* Register driver-specific class constants */
	zend_declare_class_constant_long(php_pdo_get_dbh_ce(), "DUCKDB_ATTR_UNBUFFERED", sizeof("DUCKDB_ATTR_UNBUFFERED") - 1, (zend_long)PDO_DUCKDB_ATTR_UNBUFFERED);
	zend_declare_class_constant_long(php_pdo_get_dbh_ce(), "DUCKDB_ATTR_CONFIG", sizeof("DUCKDB_ATTR_CONFIG") - 1, (zend_long)PDO_DUCKDB_ATTR_CONFIG);
	zend_declare_class_constant_long(php_pdo_get_dbh_ce(), "DUCKDB_ATTR_INIT_COMMAND", sizeof("DUCKDB_ATTR_INIT_COMMAND") - 1, (zend_long)PDO_DUCKDB_ATTR_INIT_COMMAND);

	/* Override PDOStatement::{execute,bindValue,bindParam} once at module init (single-threaded).
	   This replaces the global handler for ALL PDO drivers, but our wrapper
	   calls the saved original handler which dispatches correctly. */
	zend_class_entry *pdo_stmt_ce = zend_hash_str_find_ptr(CG(class_table), "pdostatement", sizeof("pdostatement") - 1);
	if (pdo_stmt_ce) {
		zend_function *func = zend_hash_str_find_ptr(&pdo_stmt_ce->function_table, "execute", sizeof("execute") - 1);
		if (func) {
			original_pdo_stmt_execute = func->internal_function.handler;
			func->internal_function.handler = (zif_handler)pdo_duckdb_stmt_execute_override;
		}
		func = zend_hash_str_find_ptr(&pdo_stmt_ce->function_table, "bindvalue", sizeof("bindvalue") - 1);
		if (func) {
			original_pdo_stmt_bind_value = func->internal_function.handler;
			func->internal_function.handler = (zif_handler)pdo_duckdb_stmt_bind_value_override;
		}
		func = zend_hash_str_find_ptr(&pdo_stmt_ce->function_table, "bindparam", sizeof("bindparam") - 1);
		if (func) {
			original_pdo_stmt_bind_param = func->internal_function.handler;
			func->internal_function.handler = (zif_handler)pdo_duckdb_stmt_bind_param_override;
		}
	}

	return SUCCESS;
}

/* {{{ PHP_RINIT_FUNCTION */
PHP_RINIT_FUNCTION(pdo_duckdb)
{
	(void) type;
	(void) module_number;
	ZEND_TSRMLS_CACHE_UPDATE();
	return SUCCESS;
}
/* }}} */

/* {{{ PHP_MSHUTDOWN_FUNCTION */
PHP_MSHUTDOWN_FUNCTION(pdo_duckdb)
{
	(void) type;
	(void) module_number;

	php_pdo_unregister_driver(&pdo_duckdb_driver);
	duckdb_destroy_instance_cache(&pdo_duckdb_instance_cache);
	return SUCCESS;
}
/* }}} */

/* {{{ PHP_RSHUTDOWN_FUNCTION */
PHP_RSHUTDOWN_FUNCTION(pdo_duckdb)
{
	(void) type;
	(void) module_number;
	return SUCCESS;
}
/* }}} */

/* {{{ PHP_MINFO_FUNCTION */
PHP_MINFO_FUNCTION(pdo_duckdb)
{
	(void)zend_module;
	php_info_print_table_start();
	php_info_print_table_header(2, "PDO Driver for DuckDB", "enabled");
	php_info_print_table_row(2, "DuckDB Library Version", duckdb_library_version());
	php_info_print_table_row(2, "pdo_duckdb Extension Version", PHP_PDO_DUCKDB_VERSION);
	if (zend_hash_str_exists(&module_registry, "swoole", sizeof("swoole") - 1)) {
		php_info_print_table_row(2, "Swoole", pdo_duckdb_swoole_loaded() ? "OK" : "FAIL: loaded after pdo_duckdb");
	} else {
		php_info_print_table_row(2, "Swoole", "no");
	}
	php_info_print_table_end();
}
/* }}} */

/* {{{ pdo_duckdb_fiber_active */
/* Return the active fiber from C code so C++ files avoid referencing EG()
 * directly (which would import _tsrm_ls_cache with C++ linkage on ZTS). */
void *pdo_duckdb_fiber_active(void)
{
	return EG(active_fiber);
}
/* }}} */

/* {{{ pdo_duckdb_module_entry */
zend_module_entry pdo_duckdb_module_entry = {
	STANDARD_MODULE_HEADER,
	"pdo_duckdb",
	NULL,                           /* functions */
	PHP_MINIT(pdo_duckdb),
	PHP_MSHUTDOWN(pdo_duckdb),
	PHP_RINIT(pdo_duckdb),
	PHP_RSHUTDOWN(pdo_duckdb),
	PHP_MINFO(pdo_duckdb),
	PHP_PDO_DUCKDB_VERSION,
	STANDARD_MODULE_PROPERTIES};
/* }}} */

#ifdef COMPILE_DL_PDO_DUCKDB
ZEND_TSRMLS_CACHE_DEFINE()
ZEND_GET_MODULE(pdo_duckdb)
#endif
