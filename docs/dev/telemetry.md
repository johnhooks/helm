# Browser error telemetry

The production core script sends error diagnostics to `POST /helm/v1/telemetry/errors` using WordPress `apiFetch` authentication. Reports are written to the application log as `client.error`; they do not become ship actions or ship log entries.

Reports include the event, client timestamp, page path, screen, browser, script build, and available error details. Details can include error stacks, nested causes, React component stacks, and failed request paths and statuses. The server supplies the authenticated user ID. An optional ship ID must belong to that user.

Reporting covers error-level entries in the browser logger, failed `apiFetch` requests, caught React render failures, uncaught errors, and unhandled promise rejections. User-facing error messages remain separate from these diagnostics. Aborted requests and failures of telemetry itself are ignored.

The browser suppresses duplicate reports for a minute and sends at most 20 reports per minute. The server also limits each user to 20 reports per minute and rejects bodies over 24 KiB. The browser applies depth, length, and entry limits when serializing details. Neither the browser nor the telemetry controller redacts diagnostic contents. If redaction is needed, it belongs in the log ingestor. The transport does not automatically collect request headers, request bodies, cookies, or response bodies.

Potentially sensitive data includes user and ship IDs, browser information, private game state, and user-provided text embedded in error messages or attached context. Error stacks and failed request URLs can contain hostnames, internal paths, URL query values, tokens, nonces, or credentials. Explicitly attached diagnostic data can also contain authorization strings, passwords, API keys, headers, cookies, or bodies; these are logged as submitted. These fields should inform any future log ingestor redaction policy.

Reporting failures are silent and are not retried. Reports therefore help diagnose future failures but do not guarantee delivery or recover earlier browser errors. The existing browser log buffer remains available locally.

On the local Lando installation, application logs are available in `tmp/logs/helm-YYYY-MM-DD.log`. Search for `client.error` and correlate the server timestamp, user, ship, request, and build with other application events. Client timestamps are diagnostic context; the server log timestamp determines when a report arrived.
