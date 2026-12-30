# Security Policy

Security issues are handled like any other issue:
All opened issues are checked, verified, and fixed if necessary.\
Security issues in this repository cover the code of pdo_duckdb, not the code of DuckDB itself.\
For security issues regarding DuckDB extensions, please refer to the security policy of the corresponding extension.
This is a personal non-commercial project, so there is no bug bounty program.

## Security checks

All CI workflows use minimal privileges and are audited by zizmor.
All CI jobs use actions from trusted authors, pinned to commit hashes, monitored by Dependabot.\
The repository is scanned for leaked secrets by Trivy, its supply-chain is tracked by OpenSSF Scorecard.\
All code is tested using AddressSanitizer (ASAN), UndefinedBehaviorSanitizer (UBSAN), ThreadSanitizer (TSAN), Valgrind and GitHub CodeQL.
All release files are scanned with ClamAV for malware before publication.
Releases are additionally checked by Aikido Security on the Packagist platform, see <https://intel.aikido.dev/packages/packagist/thomas-0816/pdo-duckdb-php>.
The DuckDB static libraries are fetched from the official DuckDB GitHub releases using HTTPS.

## Supported Versions

Security issues and bugs are fixed for actively supported releases.
Currently these are the 1.5.x and 2.0.x release lines.
Each release line is supported until the end of its DuckDB support timeline. See the DuckDB [release calendar](https://duckdb.org/release_calendar) for details.

## Reporting a Vulnerability

Please open an issue ticket in this repository on GitHub.
Please include enough information to reproduce and verify the issue, for example the
affected version, PHP version, platform, and a minimal example.

## Security Model

DuckDB is an embedded engine: it runs inside the host process, with the privileges of that process.\
In pdo_duckdb, that process is PHP. Similar to SQLite, DuckDB has no concept of users or privileges inside the engine.
The PHP application controls which SQL is executed and which database files are opened.\
Databases and data files (Parquet, CSV, JSON, etc.) are assumed to come from a trusted writer.\
A DuckDB SQL query can read and write local and remote files, open network connections, install and load extensions.
Executing untrusted SQL is unsafe by design. Use data binding for untrusted input. Don't use data bindings for identifiers like table names, column names or file names.\
Quack servers accept connections from the network. An authenticated client with a valid token is trusted with the full SQL capabilities of the server process.\
Extensions execute native code in the host process. Only install and load extensions you trust.\
Using the settings lock_configuration, allowed_directories, enable_external_access, allow_community_extensions is recommended.
Setting resource limits with threads, memory_limit, max_execution_time, max_temp_directory_size is also recommended.
