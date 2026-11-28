/**
 * Helm Core webpack entry point.
 *
 * Bundles data, errors, and logger into a standalone WordPress
 * script (handle: helm-core). Consumer entries externalize imports
 * to window.helm.core, so the code is loaded once and shared.
 */
export * from './index';
import { initializeTelemetry } from './telemetry';

initializeTelemetry();
