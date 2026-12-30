#ifdef HAVE_CONFIG_H
#include "config.h"
#endif

#include "php.h"
#include "php_ini.h"
#include "ext/standard/info.h"
#include "ext/pdo/php_pdo.h"
#include "ext/pdo/php_pdo_driver.h"
#include "ext/standard/base64.h"
#include "Zend/zend_exceptions.h"
#include "php_pdo_duckdb.h"
#ifdef HAVE_STRINGS_H
#include <strings.h>
#endif
#include <stdlib.h>

/* Forward declaration of statement methods (defined in duckdb_statement.c) */
extern struct pdo_stmt_methods duckdb_stmt_methods;

/* Check DuckDB's internal transaction state from the connection context */
extern int duckdb_has_active_transaction(duckdb_connection conn);

/* Strip null bytes and replace :name with $name for DuckDB compatibility.
   DuckDB uses $style named parameters, not :style. */
static inline char* zstr_prepare(zend_string *str)
{
	const char *src = ZSTR_VAL(str);
	size_t len = ZSTR_LEN(str);
	char *dst = emalloc(len + 1);
	size_t j = 0;
	int in_sq = 0;
	int in_dq = 0;

	for (size_t i = 0; i < len; i++) {
		if (src[i] == '\0') {
			continue;
		}
		if (src[i] == '\'' && !in_dq) {
			in_sq = !in_sq;
		} else if (src[i] == '"' && !in_sq) {
			in_dq = !in_dq;
		}
		if (!in_sq && !in_dq && src[i] == ':' && i + 1 < len &&
		    ((src[i+1] >= 'a' && src[i+1] <= 'z') ||
		     (src[i+1] >= 'A' && src[i+1] <= 'Z') ||
		     src[i+1] == '_') &&
		    (i == 0 || src[i-1] != ':')) {
			dst[j++] = '$';
		} else {
			dst[j++] = src[i];
		}
	}
	dst[j] = '\0';
	return dst;
}

/* strip zero bytes */
static inline zend_string *zstr_strip_zerobytes(const zend_string *str)
{
	const char *src = ZSTR_VAL(str);
	size_t len = ZSTR_LEN(str);

	if (memchr(src, '\0', len) == NULL) {
		return zend_string_copy((zend_string *) str);
	}

	zend_string *dst = zend_string_alloc(len, 0);
	char *out = ZSTR_VAL(dst);
	size_t j = 0;
	for (size_t i = 0; i < len; i++) {
		if (src[i] != '\0') {
			out[j++] = src[i];
		}
	}
	out[j] = '\0';
	ZSTR_LEN(dst) = j;
	return dst;
}

static void duckdb_handle_closer(pdo_dbh_t *dbh)
{
	pdo_duckdb_db_handle *H = (pdo_duckdb_db_handle *) dbh->driver_data;
	if (H) {
		if (H->conn) {
			duckdb_interrupt(H->conn);
			duckdb_disconnect(&H->conn);
			H->conn = NULL;
		}
		if (H->db) {
			duckdb_close(&H->db);
			H->db = NULL;
		}
		if (H->thread_lock) {
			pdo_duckdb_thread_lock_free(H->thread_lock);
		}
		efree(H);
		dbh->driver_data = NULL;
	}
}

/* ---------------- connection factory ---------------- */
int duckdb_handle_factory(pdo_dbh_t *dbh, zval *driver_options)
{
	if (dbh->is_persistent) {
		zend_throw_exception_ex(php_pdo_get_exception(), 0, "SQLSTATE[IM001]: pdo_duckdb does not support persistent connections");
		return 0;
	}

	pdo_duckdb_db_handle *H;
	const char *data_source = dbh->data_source;
	char *dbname = NULL, *err = NULL, *init_command = NULL;
	duckdb_state state;
	duckdb_config config = NULL;

	H = ecalloc(1, sizeof(pdo_duckdb_db_handle));
	H->error_msg[0] = '\0';
	H->emulate_prepares = (int) pdo_attr_lval(driver_options, PDO_ATTR_EMULATE_PREPARES, 0);
	H->thread_lock = pdo_duckdb_thread_lock_new();
	H->swoole_loaded = pdo_duckdb_swoole_loaded();
	dbh->driver_data = H;

	/* Extract path — PDO passes the part after the first colon */
	dbname = estrdup(data_source);

	/* reset defaults (missing in alpine) */
	if (duckdb_create_config(&config) == DuckDBSuccess) {
		duckdb_set_config(config, "autoinstall_known_extensions", "true");
		duckdb_set_config(config, "autoload_known_extensions", "true");
	}

	if (driver_options && Z_TYPE_P(driver_options) == IS_ARRAY) {
		zval *config_zval = zend_hash_index_find(Z_ARRVAL_P(driver_options), PDO_DUCKDB_ATTR_CONFIG);
		if (config_zval && Z_TYPE_P(config_zval) == IS_ARRAY && config) {
			zend_string *key;
			zval *val;
			ZEND_HASH_FOREACH_STR_KEY_VAL(Z_ARRVAL_P(config_zval), key, val) {
				if (key) {
					zend_string *str_val;
					if (Z_TYPE_P(val) == IS_TRUE) {
						str_val = zend_string_init("true", 5, 0);
					} else if (Z_TYPE_P(val) == IS_FALSE) {
						str_val = zend_string_init("false", 5, 0);
					} else {
						str_val = zval_get_string(val);
					}
					if (strcasecmp(ZSTR_VAL(key), "timezone") == 0) {
						init_command = emalloc(ZSTR_LEN(str_val) + 20);
						sprintf(init_command, "SET TimeZone = '%s'; ", ZSTR_VAL(str_val));
					} else if (strcasecmp(ZSTR_VAL(key), "force_mbedtls_unsafe") == 0) { // crashes, skip
						zend_string_release(str_val);
						continue;
					} else {
						duckdb_set_config(config, ZSTR_VAL(key), ZSTR_VAL(str_val));
					}
					zend_string_release(str_val);
				}
			}
			ZEND_HASH_FOREACH_END();
		}
	}

	if (H->swoole_loaded && !EG(active_fiber)) {
		state = pdo_duckdb_swoole_get_or_create_from_cache(H->thread_lock, pdo_duckdb_instance_cache, (strcmp(dbname, ":memory:") == 0) ? NULL : dbname, &H->db, config, &err);
	} else {
		state = duckdb_get_or_create_from_cache(pdo_duckdb_instance_cache, (strcmp(dbname, ":memory:") == 0) ? NULL : dbname, &H->db, config, &err);
	}

	if (config) {
		duckdb_destroy_config(&config);
	}

	if (state != DuckDBSuccess) {
		zend_throw_exception_ex(php_pdo_get_exception(), 0, "SQLSTATE[HY000]: Could not open DuckDB database: %s", err ? err : "unknown error");
		if (err) duckdb_free(err);
		if (H->thread_lock) {
			pdo_duckdb_thread_lock_free(H->thread_lock);
		}
		efree(init_command);
		efree(dbname);
		dbh->driver_data = NULL;
		efree(H);
		return 0;
	}
	if (err) duckdb_free(err);
	efree(dbname);

	if (H->swoole_loaded && !EG(active_fiber)) {
		state = pdo_duckdb_swoole_connect(H->thread_lock, H->db, &H->conn);
	} else {
		state = duckdb_connect(H->db, &H->conn);
	}
	if (state != DuckDBSuccess) {
		duckdb_close(&H->db);
		zend_throw_exception_ex(php_pdo_get_exception(), 0, "SQLSTATE[HY000]: Could not create DuckDB connection");
		if (H->thread_lock) {
			pdo_duckdb_thread_lock_free(H->thread_lock);
		}
		efree(init_command);
		dbh->driver_data = NULL;
		efree(H);
		return 0;
	}

	/* execute PDO::DUCKDB_ATTR_INIT_COMMAND */
	zval *init_zval = NULL;
	if (driver_options && Z_TYPE_P(driver_options) == IS_ARRAY) {
		init_zval = zend_hash_index_find(Z_ARRVAL_P(driver_options), PDO_DUCKDB_ATTR_INIT_COMMAND);
		if (init_zval && Z_TYPE_P(init_zval) == IS_STRING) {
			zend_string *prepared_init = zstr_strip_zerobytes(Z_STR_P(init_zval));
			size_t prev = init_command ? strlen(init_command) : 0;
			init_command = erealloc(init_command, prev + ZSTR_LEN(prepared_init) + 1);
			memcpy(init_command + prev, ZSTR_VAL(prepared_init), ZSTR_LEN(prepared_init) + 1);
			zend_string_release(prepared_init);
		}
	}
	if (init_command && strlen(init_command) > 0) {
		duckdb_result res;
		if (H->swoole_loaded && !EG(active_fiber)) {
			state = pdo_duckdb_swoole_query(H->thread_lock, H->conn, init_command, &res);
		} else if (H->thread_lock) {
			state = pdo_duckdb_fiber_query(H->thread_lock, H->conn, init_command, &res);
		} else {
			state = duckdb_query(H->conn, init_command, &res);
		}
		if (state != DuckDBSuccess) {
			const char *msg = duckdb_result_error(&res);
			zend_throw_exception_ex(php_pdo_get_exception(), 0, "SQLSTATE[HY000]: Could not execute init command: %s", msg ? msg : "unknown error");
			duckdb_destroy_result(&res);
			efree(init_command);
			duckdb_handle_closer(dbh);
			return 0;
		}
		duckdb_destroy_result(&res);
	}
	efree(init_command);

	/* Assign db handle methods */
	dbh->methods = &duckdb_methods;
	dbh->alloc_own_columns = 1;

	return 1;
}

static bool duckdb_handle_preparer(pdo_dbh_t *dbh, zend_string *sql, pdo_stmt_t *stmt, zval *driver_options)
{
	(void)driver_options;
	pdo_duckdb_db_handle *H = (pdo_duckdb_db_handle *) dbh->driver_data;
	pdo_duckdb_stmt *S;

	S = ecalloc(1, sizeof(pdo_duckdb_stmt));
	stmt->driver_data = S;
	S->stmt = NULL;
	S->thread_lock = H->thread_lock;
	S->swoole_loaded = H->swoole_loaded;
	S->result_set = 0;
	S->done = 0;
	S->chunk = NULL;
	S->chunk_idx = 0;
	S->chunk_size = 0;

	if (H->emulate_prepares) {
		/* Emulated prepare: PDO core expands the bound parameters into stmt->active_query_string at execute time.
		   duckdb_stmt_execute() then prepares and executes that expanded SQL. Nothing is prepared here.
		   duckdb_prepare() takes a NUL-terminated string, so strip NULs from the SQL template.
		   Bound values are stripped the same way by duckdb_handle_quoter(). */
		stmt->methods = &duckdb_stmt_methods;
		stmt->supports_placeholders = PDO_PLACEHOLDER_NONE;
		zend_string *clean = zstr_strip_zerobytes(stmt->query_string);
		zend_string_release(stmt->query_string);
		stmt->query_string = clean;
		return true;
	}

	char *prepared_sql = zstr_prepare(sql);
	duckdb_state state;
	if (H->swoole_loaded && !EG(active_fiber)) {
		state = pdo_duckdb_swoole_prepare(H->thread_lock, H->conn, prepared_sql, &S->stmt);
	} else if (H->thread_lock) {
		state = pdo_duckdb_fiber_prepare(H->thread_lock, H->conn, prepared_sql, &S->stmt);
	} else {
		state = duckdb_prepare(H->conn, prepared_sql, &S->stmt);
	}
	efree(prepared_sql);

	if (state != DuckDBSuccess) {
		const char *err = S->stmt ? duckdb_prepare_error(S->stmt) : NULL;
		zend_throw_exception_ex(php_pdo_get_exception(), 0, "SQLSTATE[HY000]: %s", err ? err : "prepare error");
		if (S->stmt) {
			duckdb_destroy_prepare(&S->stmt);
		}
		stmt->driver_data = NULL;
		efree(S);
		return false;
	}

	stmt->methods = &duckdb_stmt_methods;
	stmt->supports_placeholders = PDO_PLACEHOLDER_POSITIONAL | PDO_PLACEHOLDER_NAMED;
	return true;
}

/* ---------------- exec (direct, non‑prepared) ---------------- */
static zend_long duckdb_handle_doer(pdo_dbh_t *dbh, const zend_string *sql)
{
	pdo_duckdb_db_handle *H = (pdo_duckdb_db_handle *) dbh->driver_data;
	duckdb_result result;
	zend_string *prepared_sql = zstr_strip_zerobytes(sql);
	duckdb_state state;
	if (H->swoole_loaded && !EG(active_fiber)) {
		state = pdo_duckdb_swoole_query(H->thread_lock, H->conn, ZSTR_VAL(prepared_sql), &result);
	} else if (H->thread_lock) {
		state = pdo_duckdb_fiber_query(H->thread_lock, H->conn, ZSTR_VAL(prepared_sql), &result);
	} else {
		state = duckdb_query(H->conn, ZSTR_VAL(prepared_sql), &result);
	}
	zend_string_release(prepared_sql);
	if (state != DuckDBSuccess) {
		const char *err = duckdb_result_error(&result);
		zend_throw_exception_ex(php_pdo_get_exception(), 0, "SQLSTATE[HY000]: %s", err ? err : "query error");
		duckdb_destroy_result(&result);
		return -1;
	}
	idx_t rows = duckdb_rows_changed(&result);
	duckdb_destroy_result(&result);
	return (zend_long) rows;
}

static zend_string* duckdb_handle_quoter(pdo_dbh_t *dbh, const zend_string *unquoted, enum pdo_param_type param_type)
{
	(void) dbh;

	if (PDO_PARAM_TYPE(param_type) == PDO_PARAM_LOB) {
		/* A BLOB literal round-trips arbitrary bytes, and DuckDB implicitly
		   casts it for VARCHAR and JSON targets. Used by emulated prepares. */
		zend_string *encoded = php_base64_encode((const unsigned char *) ZSTR_VAL(unquoted), ZSTR_LEN(unquoted));
		zend_string *q = zend_strpprintf(0, "from_base64('%s')", ZSTR_VAL(encoded));
		zend_string_release(encoded);
		return q;
	}

	zend_string *q = zend_string_alloc(ZSTR_LEN(unquoted) * 2 + 3, 0);
	char *p = ZSTR_VAL(q);
	size_t i, j = 1;
	p[0] = '\'';
	for (i = 0; i < ZSTR_LEN(unquoted); i++) {
		char c = ZSTR_VAL(unquoted)[i];
		if (c == '\0') {
			continue;
		}
		if (c == '\'') {
			p[j++] = '\'';
		}
		p[j++] = c;
	}
	p[j++] = '\'';
	p[j] = '\0';
	ZSTR_LEN(q) = j;
	return q;
}

static bool duckdb_handle_begin(pdo_dbh_t *dbh)
{
	pdo_duckdb_db_handle *H = (pdo_duckdb_db_handle *) dbh->driver_data;
	duckdb_result res;
	duckdb_state st;
	if (H->swoole_loaded && !EG(active_fiber)) {
		st = pdo_duckdb_swoole_query(H->thread_lock, H->conn, "BEGIN TRANSACTION", &res);
	} else if (H->thread_lock) {
		st = pdo_duckdb_fiber_query(H->thread_lock, H->conn, "BEGIN TRANSACTION", &res);
	} else {
		st = duckdb_query(H->conn, "BEGIN TRANSACTION", &res);
	}
	if (st != DuckDBSuccess) {
		const char *err = duckdb_result_error(&res);
		snprintf(H->error_msg, sizeof(H->error_msg), err != NULL && err[0] != '\0' ? "%s" : "unknown error", err);
		memcpy(dbh->error_code, "HY000", sizeof(pdo_error_type));
		duckdb_destroy_result(&res);
		return false;
	}
	duckdb_destroy_result(&res);
	return true;
}

static bool duckdb_handle_commit(pdo_dbh_t *dbh)
{
	pdo_duckdb_db_handle *H = (pdo_duckdb_db_handle *) dbh->driver_data;
	duckdb_result res;
	duckdb_state st;
	if (H->swoole_loaded && !EG(active_fiber)) {
		st = pdo_duckdb_swoole_query(H->thread_lock, H->conn, "COMMIT", &res);
	} else if (H->thread_lock) {
		st = pdo_duckdb_fiber_query(H->thread_lock, H->conn, "COMMIT", &res);
	} else {
		st = duckdb_query(H->conn, "COMMIT", &res);
	}
	if (st != DuckDBSuccess) {
		const char *err = duckdb_result_error(&res);
		snprintf(H->error_msg, sizeof(H->error_msg), err != NULL && err[0] != '\0' ? "%s" : "unknown error", err);
		memcpy(dbh->error_code, "HY000", sizeof(pdo_error_type));
		duckdb_destroy_result(&res);
		return false;
	}
	duckdb_destroy_result(&res);
	return true;
}

static bool duckdb_handle_rollback(pdo_dbh_t *dbh)
{
	pdo_duckdb_db_handle *H = (pdo_duckdb_db_handle *) dbh->driver_data;
	duckdb_result res;
	duckdb_state st;
	if (H->swoole_loaded && !EG(active_fiber)) {
		st = pdo_duckdb_swoole_query(H->thread_lock, H->conn, "ROLLBACK", &res);
	} else if (H->thread_lock) {
		st = pdo_duckdb_fiber_query(H->thread_lock, H->conn, "ROLLBACK", &res);
	} else {
		st = duckdb_query(H->conn, "ROLLBACK", &res);
	}
	if (st != DuckDBSuccess) {
		const char *err = duckdb_result_error(&res);
		snprintf(H->error_msg, sizeof(H->error_msg), err != NULL && err[0] != '\0' ? "%s" : "unknown error", err);
		memcpy(dbh->error_code, "HY000", sizeof(pdo_error_type));
		duckdb_destroy_result(&res);
		return false;
	}
	duckdb_destroy_result(&res);
	return true;
}

static zend_string* duckdb_handle_last_id(pdo_dbh_t *dbh, const zend_string *name)
{
	(void) dbh;
	(void) name;
	/* DuckDB doesn't maintain a global last rowid; we can use sequences
	   if the user creates them. This is a placeholder. */
	return zend_string_init("0", 1, 0);
}

static void duckdb_fetch_error(pdo_dbh_t *dbh, pdo_stmt_t *stmt, zval *info)
{
	(void)stmt;
	pdo_duckdb_db_handle *H = (pdo_duckdb_db_handle *) dbh->driver_data;
	add_next_index_long(info, 0);
	add_next_index_string(info, (H == NULL || H->error_msg[0] == '\0') ? "no error" : H->error_msg);
}

static bool duckdb_set_attribute(pdo_dbh_t *dbh, zend_long attr, zval *val)
{
	pdo_duckdb_db_handle *H = (pdo_duckdb_db_handle *) dbh->driver_data;

	switch (attr) {
		case PDO_ATTR_AUTOCOMMIT:
			H->auto_commit = zval_get_long(val) ? 1 : 0;
			return true;
		case PDO_ATTR_EMULATE_PREPARES:
			H->emulate_prepares = zend_is_true(val) ? 1 : 0;
			return true;
		case PDO_DUCKDB_ATTR_UNBUFFERED:
			H->unbuffered = zend_is_true(val) ? 1 : 0;
			return true;
		default:
			return false;
	}
}

static int duckdb_get_attribute(pdo_dbh_t *dbh, zend_long attr, zval *val)
{
	pdo_duckdb_db_handle *H = (pdo_duckdb_db_handle *) dbh->driver_data;

	switch (attr) {
		case PDO_ATTR_CLIENT_VERSION:
		case PDO_ATTR_SERVER_VERSION:
			ZVAL_STRING(val, duckdb_library_version());
			return 1;
		case PDO_ATTR_AUTOCOMMIT:
			ZVAL_LONG(val, H->auto_commit);
			return 1;
		case PDO_ATTR_EMULATE_PREPARES:
			ZVAL_BOOL(val, H->emulate_prepares);
			return 1;
		case PDO_DUCKDB_ATTR_UNBUFFERED:
			ZVAL_BOOL(val, H->unbuffered);
			return 1;
		default:
			return 0;
	}
}

static bool duckdb_handle_in_transaction(pdo_dbh_t *dbh)
{
	pdo_duckdb_db_handle *H = (pdo_duckdb_db_handle *) dbh->driver_data;
	return duckdb_has_active_transaction(H->conn);
}

/* ---------------- driver method table ---------------- */
struct pdo_dbh_methods duckdb_methods = {
	duckdb_handle_closer,
	duckdb_handle_preparer,
	duckdb_handle_doer,
	duckdb_handle_quoter,
	duckdb_handle_begin,
	duckdb_handle_commit,
	duckdb_handle_rollback,
	duckdb_set_attribute,
	duckdb_handle_last_id,
	duckdb_fetch_error,
	duckdb_get_attribute,
	NULL, /* check_liveness */
	NULL, /* get_driver_methods */
	NULL, /* persistent_shutdown */
	duckdb_handle_in_transaction,
	NULL, /* get_gc */
#if PHP_VERSION_ID >= 80400
	NULL /* scanner */
#endif
};
