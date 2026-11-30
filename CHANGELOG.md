# Changelog

All notable changes to this project are recorded here. The format follows
Keep a Changelog, and the project uses semantic versioning.

## 1.0.0 (30 November 2026)

First public release.

* Timing spans with nesting, total time and self time
* Marks, memory tracking per span and a runtime environment snapshot
* Database query tracking with repeated query (N+1) detection
* ProfiledPdo, a drop in PDO replacement that times every query
* Advisor with plain language hints (Xdebug, OPcache, assertions, memory, slow or repeated queries)
* Text, JSON, HTML and Server Timing reporters
* File, output and callback sinks, plus automatic reporting at shutdown
* Micro benchmark runner with median, percentile and standard deviation
* Support for PHP 8.4, 8.5 and 8.6, no runtime dependencies
