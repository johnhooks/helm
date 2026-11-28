import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import { log } from '@helm/core';
import { ReportableErrorBoundary } from './reportable-error-boundary';
import { HelmErrorFallback } from './helm-error-fallback';

function BrokenShip(): never {
	throw new TypeError('Private ship renderer details');
}

describe('ReportableErrorBoundary', () => {
	it('logs technical error and component stacks while rendering the safe fallback', () => {
		const report = vi.spyOn(log, 'error');
		const consoleError = vi
			.spyOn(console, 'error')
			.mockImplementation(() => {});
		try {
			render(
				<ReportableErrorBoundary FallbackComponent={HelmErrorFallback}>
					<BrokenShip />
				</ReportableErrorBoundary>
			);
			expect(
				screen.queryByText('Private ship renderer details')
			).not.toBeInTheDocument();
			expect(report).toHaveBeenCalledOnce();
			expect(report).toHaveBeenCalledWith(
				'client.render_failed',
				expect.objectContaining({
					error: expect.any(TypeError),
					component_stack: expect.stringContaining('BrokenShip'),
				})
			);
		} finally {
			report.mockRestore();
			consoleError.mockRestore();
		}
	});
});
