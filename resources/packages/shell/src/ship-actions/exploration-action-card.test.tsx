import { act, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import apiFetch from '@wordpress/api-fetch';
import { clearEntries, getEntries, HelmError } from '@helm/core';
vi.mock('@wordpress/api-fetch', () => ({ default: vi.fn() }));
import type { ShipAction } from '@helm/actions';
import { ExplorationActionCard } from './exploration-action-card';
import { SystemRecordsProvider } from '../components/system-records-provider';

const base: ShipAction<'survey'> = {
	id: 10,
	ship_post_id: 42,
	type: 'survey',
	status: 'pending',
	params: { node_id: 7 },
	result: { power_per_hour: 10.2, cycle_seconds: 60 },
	deferred_until: '2026-12-01T12:01:00Z',
	created_at: '2026-12-01T12:00:00Z',
	updated_at: '2026-12-01T12:00:00Z',
};

describe('Exploration action cards', () => {
	afterEach(() => vi.useRealTimers());
	it('counts down and waits for a server result without pretending completion', () => {
		vi.useFakeTimers();
		vi.setSystemTime(new Date(base.created_at));
		render(<ExplorationActionCard action={base} />);
		expect(screen.getByText('1:00')).toBeInTheDocument();
		act(() => vi.advanceTimersByTime(61000));
		expect(screen.getByText('Awaiting update')).toBeInTheDocument();
		expect(screen.queryByText(/Survey complete/)).not.toBeInTheDocument();
	});
	it('opens records for the surveyed system from its action card', () => {
		const records = vi.fn(() => <p>Recorded discoveries</p>);
		render(
			<SystemRecordsProvider renderRecords={records}>
				<ExplorationActionCard action={base} />
			</SystemRecordsProvider>
		);
		fireEvent.click(
			screen.getByRole('button', { name: 'View system discoveries' })
		);
		expect(records).toHaveBeenCalledWith(7, expect.any(Function), base.id);
		expect(screen.getByRole('dialog')).toHaveTextContent(
			'Recorded discoveries'
		);
	});
	it('shows recovery progress and a stop control without scan study statistics', () => {
		const action: ShipAction<'mine'> = {
			...base,
			type: 'mine',
			status: 'running',
			params: { node_id: 7, discovery_key: 'deposit', quantity: 10 },
			result: {
				continuous: true,
				cycle_seconds: 60,
				power_cost: 2,
				spent_power: 4,
				completed_cycles: 1,
				resource: 'iron_ore',
				quantity: 10,
				remaining_units: 15,
			},
		};
		render(<ExplorationActionCard action={action} />);
		expect(
			screen.getByRole('button', { name: 'Stop recovery' })
		).toBeInTheDocument();
		expect(screen.getByText('4.0 MJ')).toBeVisible();
		expect(screen.getByText('Ore').closest('dl')).toHaveTextContent('10');
		expect(screen.getByText(/iron ore/)).toBeInTheDocument();
		expect(screen.queryByText(/study hours/)).not.toBeInTheDocument();
	});
	it('renders discovered objects and a recovered module from server results', () => {
		const action: ShipAction<'salvage'> = {
			...base,
			type: 'salvage',
			params: { node_id: 7, discovery_key: 'wreck' },
			status: 'fulfilled',
			result: {
				items: [{ inventory_id: 9, product_id: 3, label: 'ACU Mk I' }],
			},
		};
		render(<ExplorationActionCard action={action} />);
		fireEvent.click(
			screen.getByRole('button', { name: /^Recovered modules/ })
		);
		expect(screen.getByText('ACU Mk I')).toBeInTheDocument();
		expect(screen.queryByText('Awaiting update')).not.toBeInTheDocument();
	});
});

it('uses the common action error display and retains the stop failure cause', async () => {
	clearEntries();
	vi.mocked(apiFetch).mockRejectedValueOnce({
		code: 'helm.action.locked',
		message: 'Internal lock detail',
		data: { status: 409 },
	});
	render(<ExplorationActionCard action={base} />);
	fireEvent.click(screen.getByRole('button', { name: 'Stop scanning' }));
	expect(
		await screen.findByText('helm.actions.invalid_response')
	).toBeInTheDocument();
	expect(
		screen.getByText(
			'Unable to stop the operation. Retry after the next update.'
		)
	).toBeInTheDocument();
	expect(screen.queryByText('Internal lock detail')).toBeNull();
	const failure = (
		getEntries().find((entry) => entry.message === 'actions.stop_failed')
			?.data as { error: HelmError }
	).error;
	expect(failure.cause).toMatchObject({
		message: 'helm.action.locked',
		data: { status: 409 },
	});
});
