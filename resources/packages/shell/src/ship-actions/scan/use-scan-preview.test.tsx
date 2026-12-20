import { act, renderHook, waitFor } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { HelmError } from '@helm/errors';
import apiFetch from '@wordpress/api-fetch';
import { useScanPreview } from './use-scan-preview';
import type { ScanRoutePreview } from '@helm/actions';

vi.mock('@wordpress/api-fetch', () => ({ default: vi.fn() }));

const params = { source_node_id: 1, target_node_id: 2 };
const forecast: ScanRoutePreview = {
	distance_ly: 2.4,
	retained_work: 0,
	work_per_hour: 30,
	initial_power: 100,
	maximum_power: 100,
	initial_draw: 12,
	recharge_per_hour: 10,
	stop_after_seconds: null,
	points: [{ hours: 0, power: 100, chance: 0, draw: 12 }],
};

describe('useScanPreview', () => {
	beforeEach(() => vi.mocked(apiFetch).mockReset());

	it('loads a read-only preview and discards responses for an old destination', async () => {
		let first!: (value: ScanRoutePreview) => void;
		let second!: (value: ScanRoutePreview) => void;
		vi.mocked(apiFetch).mockImplementationOnce(
			() =>
				new Promise((resolve) => {
					first = resolve;
				})
		);
		vi.mocked(apiFetch).mockImplementationOnce(
			() =>
				new Promise((resolve) => {
					second = resolve;
				})
		);
		const { result, rerender } = renderHook(
			({ target }) =>
				useScanPreview(
					42,
					{ ...params, target_node_id: target },
					'normal'
				),
			{ initialProps: { target: 2 } }
		);
		expect(result.current.loading).toBe(true);
		const request = vi.mocked(apiFetch).mock.calls[0][0];
		expect(request.path).toContain('/ships/42/actions/scan-preview?');
		expect(request.path).toContain('source_node_id=1');
		rerender({ target: 3 });
		expect(request.signal?.aborted).toBe(true);
		await act(async () => first(forecast));
		expect(result.current.preview).toBeUndefined();
		await act(async () => second({ ...forecast, distance_ly: 6.5 }));
		expect(result.current.preview?.distance_ly).toBe(6.5);
		expect(result.current.loading).toBe(false);
	});

	it('retains safe details and ignores a late rejection for an aborted target', async () => {
		let rejectOld!: (reason: unknown) => void;
		vi.mocked(apiFetch)
			.mockImplementationOnce(
				() =>
					new Promise((_, reject) => {
						rejectOld = reject;
					})
			)
			.mockRejectedValueOnce(HelmError.safe('scan', 'Sensors offline'));
		const { result, rerender } = renderHook(
			(target: number) =>
				useScanPreview(
					42,
					{ ...params, target_node_id: target },
					'normal'
				),
			{ initialProps: 2 }
		);
		rerender(3);
		await waitFor(() =>
			expect(result.current.error).toBe('Sensors offline')
		);
		await act(async () => rejectOld(new Error('stale diagnostic')));
		expect(result.current.error).toBe('Sensors offline');
	});

	it('retries failures and refreshes when the ship configuration changes', async () => {
		vi.mocked(apiFetch)
			.mockRejectedValueOnce({
				code: 'helm.navigation.scan_failed',
				message: 'Scan unavailable',
			})
			.mockResolvedValue(forecast);
		const { result, rerender } = renderHook(
			({ mode }) => useScanPreview(42, params, mode),
			{ initialProps: { mode: 'normal' } }
		);
		await waitFor(() =>
			expect(result.current.error).toBe('Scan unavailable')
		);
		act(() => result.current.retry());
		await waitFor(() => expect(result.current.preview).toEqual(forecast));
		rerender({ mode: 'overdrive' });
		await waitFor(() => expect(apiFetch).toHaveBeenCalledTimes(3));
	});
});
