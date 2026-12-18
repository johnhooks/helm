# Browser error telemetry

The production core script sends error diagnostics to `POST /helm/v1/telemetry/errors` using WordPress `apiFetch` authentication. Reports are written to the application log as `client.error`; they do not become ship actions or ship log entries.

Reports include the event, client timestamp, page path, screen, browser, script build, and available error details. Details can include error stacks, nested causes, React component stacks, and failed request paths and statuses. The server supplies the authenticated user ID. An optional ship ID must belong to that user.

Reporting covers error-level entries in the browser logger, failed `apiFetch` requests, caught React render failures, uncaught errors, and unhandled promise rejections. User-facing error messages remain separate from these diagnostics. Aborted requests and failed telemetry deliveries do not trigger additional reports.

The browser suppresses duplicate reports for a minute and sends at most 20 reports per minute. The server also limits each user to 20 reports per minute and rejects bodies over 24 KiB. The browser applies depth, length, and entry limits when serializing details. Neither the browser nor the telemetry controller redacts diagnostic contents. If redaction is needed, it belongs in the log ingestor. The transport does not automatically collect request headers, request bodies, cookies, or response bodies.

Potentially sensitive data includes user and ship IDs, browser information, private game state, and user-provided text embedded in error messages or attached context. Error stacks and failed request URLs can contain hostnames, internal paths, URL query values, tokens, nonces, or credentials. Explicitly attached diagnostic data can also contain authorization strings, passwords, API keys, headers, cookies, or bodies; these are logged as submitted. These fields should inform any future log ingestor redaction policy.

DataCore worker failures include the pending operation and worker file. When
available, diagnostics preserve the original error message, stack, line and
column. A failed script download may produce only a generic browser event.
The operation and configured worker file still identify where startup stopped.

The server records a separate `rest.access_denied` warning for HTTP 401 and
403 responses on registered Helm routes, including the reporting endpoint.
The warning contains the registered route pattern, method, status and server
error code. An expired session cannot submit telemetry. The warning omits
the rejected report, query parameters, headers and cookies. Failures before
WordPress handles the request must be investigated in the web server logs.

Helm prints errors in the browser console immediately, even with
`WP_DEBUG` off. With debugging enabled, an administrator can select a
more verbose console level in Helm Settings. The browser remembers the
preference for this site. It has no effect on server reporting.

The telemetry POST uses `parse: false` so WordPress returns a raw response
on failure and skips its automatic nonce refresh and replay. If delivery
fails or the endpoint does not return HTTP 202, look for
`[helm] Unsent telemetry` with the event name and HTTP status when available.
This message omits the original payload and the response body. Helm never
retries delivery. The original console error can contain sensitive details.

On the local Lando installation, application logs are available in `tmp/logs/helm-YYYY-MM-DD.log`. Search for `client.error` and correlate the server timestamp, user, ship, request, and build with other application events. Client timestamps are diagnostic context; the server log timestamp determines when a report arrived.
