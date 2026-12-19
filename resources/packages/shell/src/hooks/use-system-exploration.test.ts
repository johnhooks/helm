import { act, renderHook, waitFor } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { useSystemExploration } from './use-system-exploration';
import { clearEntries, getEntries, HelmError } from '@helm/core';

const selection = vi.hoisted(() => ({ actions: [] as unknown[] }));
beforeEach(() => {
	fetch.mockReset();
	clearEntries();
	selection.actions = [];
});
const fetch = vi.hoisted(() => vi.fn());
vi.mock('@wordpress/api-fetch', () => ({ default: fetch }));
vi.mock('@wordpress/data', async (importOriginal) => ({
	...(await importOriginal<typeof import('@wordpress/data')>()),
	useSelect: (
		callback: (select: () => { getActions: () => unknown[] }) => unknown
	) => callback(() => ({ getActions: () => selection.actions })),
}));
describe('Private system snapshots', () => {
	it('discards a delayed reply for the previously selected system', async () => {
		let oldReply: (value: unknown) => void = () => {};
		fetch
			.mockReturnValueOnce(
				new Promise((resolve) => {
					oldReply = resolve;
				})
			)
			.mockResolvedValueOnce({ node_id: 8, survey_complete: true });
		const view = renderHook(({ node }) => useSystemExploration(42, node), {
			initialProps: { node: 7 },
		});
		view.rerender({ node: 8 });
		await waitFor(() => expect(view.result.current.data?.node_id).toBe(8));
		await act(async () => oldReply({ node_id: 7, survey_complete: false }));
		expect(view.result.current.data?.node_id).toBe(8);
		expect(fetch).toHaveBeenCalledWith({
			path: '/helm/v1/ships/42/exploration?node_id=8',
			signal: expect.any(AbortSignal),
		});
	});
});

it('discards a delayed reply for another pilot’s ship at the same node', async () => {
	let oldReply: (value: unknown) => void = () => {};
	fetch
		.mockReturnValueOnce(
			new Promise((resolve) => {
				oldReply = resolve;
			})
		)
		.mockResolvedValueOnce({ node_id: 7, discoveries: [] });
	const view = renderHook(({ ship }) => useSystemExploration(ship, 7), {
		initialProps: { ship: 42 },
	});
	view.rerender({ ship: 43 });
	await waitFor(() =>
		expect(view.result.current.data?.discoveries).toEqual([])
	);
	await act(async () =>
		oldReply({ node_id: 7, discoveries: [{ key: 'private' }] })
	);
	expect(view.result.current.data?.discoveries).toEqual([]);
});

it('ignores empty scan checkpoints and unrelated actions, but refreshes changed findings', async () => {
	const actions = [
		{
			id: 1,
			type: 'survey',
			params: { node_id: 7 },
			status: 'running',
			result: { discoveries: [], completed_cycles: 1 },
		},
	];
	// Supply a real selector input through the test's data hook override.
	selection.actions = actions;
	fetch.mockResolvedValue({ node_id: 7, survey_complete: false });
	const view = renderHook(() => useSystemExploration(42, 7));
	await waitFor(() => expect(view.result.current.loading).toBe(false));
	const count = fetch.mock.calls.length;
	actions[0] = {
		...actions[0],
		result: { discoveries: [], completed_cycles: 2 },
	};
	view.rerender();
	expect(fetch).toHaveBeenCalledTimes(count);
	selection.actions = [
		...actions,
		{
			id: 2,
			type: 'jump',
			params: { node_id: 99 },
			status: 'running',
			result: { discoveries: [], completed_cycles: 0 },
		},
	];
	view.rerender();
	expect(fetch).toHaveBeenCalledTimes(count);
	selection.actions = [
		{
			...actions[0],
			result: { discoveries: [{ key: 'planet:1' }], completed_cycles: 3 },
		},
	];
	view.rerender();
	await waitFor(() => expect(fetch).toHaveBeenCalledTimes(count + 1));
});

it('keeps structured record failures and logs the cause without exposing its detail', async () => {
	fetch.mockRejectedValueOnce({
		code: 'helm.records.denied',
		message: 'Internal permission detail',
		data: { status: 403 },
	});
	const view = renderHook(() => useSystemExploration(42, 7));
	await waitFor(() =>
		expect(view.result.current.error).toBe('Unable to load system records.')
	);
	expect(view.result.current.failure).toBeInstanceOf(HelmError);
	expect(view.result.current.failure?.cause).toMatchObject({
		message: 'helm.records.denied',
		data: { status: 403 },
	});
	expect(
		getEntries().find(
			(entry) => entry.message === 'actions.system_records_failed'
		)?.data
	).toMatchObject({
		ship_id: 42,
		node_id: 7,
		error: view.result.current.failure,
	});
});

it('does not poll while viewing saved readings', async () => {
	vi.useFakeTimers();
	fetch.mockResolvedValue({
		node_id: 7,
		discoveries: [{ kind: 'deposit', details: { remaining_units: 80 } }],
	});
	const view = renderHook(() => useSystemExploration(42, 7));
	try {
		await act(async () => {
			await vi.advanceTimersByTimeAsync(0);
			await vi.advanceTimersByTimeAsync(120_000);
		});
		expect(fetch).toHaveBeenCalledTimes(1);
	} finally {
		view.unmount();
		vi.useRealTimers();
	}
});
