import { ErrorBoundary, type ErrorBoundaryProps } from 'react-error-boundary';
import { log } from '@helm/core';

/**
 * Report once per caught render failure, rather than during fallback rendering.
 */
export function ReportableErrorBoundary(props: ErrorBoundaryProps) {
	return (
		<ErrorBoundary
			{...props}
			onError={(error, info) => {
				log.error('client.render_failed', {
					component_stack: info.componentStack,
					error,
				});
				props.onError?.(error, info);
			}}
		/>
	);
}
