import { act, renderHook, waitFor } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { clearEntries, getEntries, HelmError } from '@helm/core';
import { useSystemScanPreview } from './use-system-scan-preview';
const fetch = vi.hoisted(() => vi.fn());
vi.mock('@wordpress/api-fetch', () => ({ default: fetch }));
beforeEach(() => {
	fetch.mockReset();
	clearEntries();
});
describe('System scan preview requests', () => {
	it('waits for a matching dedicated preview and aborts outdated requests', async () => {
		let oldReply: (value: unknown) => void = () => {};
		fetch
			.mockReturnValueOnce(
				new Promise((resolve) => {
					oldReply = resolve;
				})
			)
			.mockResolvedValueOnce({ focus: 'resources', power_per_hour: 16 });
		const view = renderHook(
			({ focus }: { focus: 'survey' | 'resources' }) =>
				useSystemScanPreview(42, { node_id: 7, focus }, 'normal'),
			{ initialProps: { focus: 'survey' } }
		);
		expect(view.result.current.loading).toBe(true);
		const firstSignal = fetch.mock.calls[0][0].signal as AbortSignal;
		view.rerender({ focus: 'resources' });
		expect(firstSignal.aborted).toBe(true);
		await waitFor(() =>
			expect(view.result.current.preview?.focus).toBe('resources')
		);
		await act(async () =>
			oldReply({ focus: 'survey', power_per_hour: 10 })
		);
		expect(view.result.current.preview?.focus).toBe('resources');
		expect(fetch.mock.calls[1][0].path).toBe(
			'/helm/v1/ships/42/actions/system-scan-preview?node_id=7&focus=resources'
		);
	});
});

it('retains a REST response error as the preview failure cause', async () => {
	fetch.mockRejectedValueOnce(
		new Response(
			JSON.stringify({
				code: 'helm.scan.denied',
				message: 'Internal permission detail',
				data: { status: 403 },
			}),
			{ status: 403, headers: { 'Content-Type': 'application/json' } }
		)
	);
	const view = renderHook(() =>
		useSystemScanPreview(42, { node_id: 7 }, 'normal')
	);
	await waitFor(() =>
		expect(view.result.current.error).toBe('Unable to load scan estimates.')
	);
	expect(view.result.current.failure).toBeInstanceOf(HelmError);
	expect(view.result.current.failure?.cause).toMatchObject({
		message: 'helm.scan.denied',
		data: { status: 403 },
	});
	expect(
		getEntries().find(
			(entry) => entry.message === 'actions.system_preview_failed'
		)?.data
	).toMatchObject({
		ship_id: 42,
		node_id: 7,
		error: view.result.current.failure,
	});
});
