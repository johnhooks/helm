import { describe, it, expect } from 'vitest';
import { fireEvent, render, screen } from '@testing-library/react';
import type { ShipAction } from '@helm/actions';
import { CompleteScanCard } from './complete-scan-card';

const TARGET_NAME = 'Tau Ceti';

const baseAction: ShipAction<'scan_route'> = {
	id: 101,
	ship_post_id: 42,
	type: 'scan_route',
	status: 'running',
	params: {
		target_node_id: 7,
		source_node_id: 1,
	},
	result: null,
	deferred_until: null,
	created_at: '2026-02-16T12:00:00Z',
	updated_at: '2026-02-16T12:00:00Z',
};

describe('CompleteScanCard', () => {
	it('renders fulfilled state with waypoint count', () => {
		const action: ShipAction<'scan_route'> = {
			...baseAction,
			status: 'fulfilled',
			result: {
				distance_ly: 11.9,
				discovered_edge_ids: [1, 2],
				discovered_node_ids: [2, 7],
				path: [1, 2, 7],
				discoveries: [],
			},
		};
		render(<CompleteScanCard action={action} targetName={TARGET_NAME} />);
		expect(screen.getByText(/Tau Ceti/)).toBeInTheDocument();
		expect(screen.getByText('Route charted')).toBeVisible();
		fireEvent.click(screen.getByRole('button', { name: /Details/ }));
		expect(screen.getByText('1')).toBeInTheDocument();
		expect(screen.getByText('11.9').closest('dl')).toHaveTextContent('LY');
	});

	it.each([
		['fulfilled', [1, 7, 2], 'Scan ended'],
		['partial', [1, 7], 'Partial route'],
	] as const)(
		'uses the end of the confirmed path for a %s scan',
		(status, path, outcome) => {
			render(
				<CompleteScanCard
					action={{
						...baseAction,
						status,
						result: {
							path: [...path],
							discovered_node_ids: [2, 7],
						},
					}}
					targetName={TARGET_NAME}
				/>
			);
			expect(screen.getByText(outcome)).toBeVisible();
			expect(screen.queryByText('Route charted')).not.toBeInTheDocument();
		}
	);

	it.each(['fulfilled', 'partial'] as const)(
		'shows the server stop reason for a %s scan',
		(status) => {
			const action: ShipAction<'scan_route'> = {
				...baseAction,
				status,
				result: {
					path: [1],
					discoveries: [],
					discovered_node_ids: [],
					discovered_edge_ids: [],
					progress: {
						cycle_seconds: 420,
						completed_cycles: 10,
						cycle_number: 10,
						discovery_depth: 0,
						accumulated_work: 4,
						required_work: 72,
						work_progress: 4 / 72,
						estimated_peak_seconds: null,
						discovery_chance: null,
						maximum_discovery_chance: 0.6,
						next_cycle_cost: { power: 0 },
						spent: { power: 10 },
						stop_reason: 'cycle_limit_reached',
						stop_message: 'Scanning stopped at its cycle limit.',
					},
				},
			};
			render(
				<CompleteScanCard action={action} targetName={TARGET_NAME} />
			);
			expect(screen.getByText('Cycle limit reached')).toBeVisible();
			expect(screen.queryByText('Route charted')).not.toBeInTheDocument();
			fireEvent.click(screen.getByRole('button', { name: /Details/ }));
			expect(
				screen.getByText('Scanning stopped at its cycle limit.')
			).toBeInTheDocument();
		}
	);

	it.each(['failed', 'fulfilled'] as const)(
		'shows spent energy and leg work for %s power stops without inventing a final roll',
		(status) => {
			const action: ShipAction<'scan_route'> = {
				...baseAction,
				status,
				updated_at: '2026-02-16T13:40:00Z',
				result: {
					error: {
						code: 'helm.ship.insufficient_power',
						message: 'Power too low.',
					},
					progress: {
						cycle_seconds: 300,
						completed_cycles: 19,
						cycle_number: 19,
						discovery_depth: 0,
						accumulated_work: 36,
						required_work: 72,
						work_progress: 0.5,
						estimated_peak_seconds: null,
						discovery_chance: null,
						maximum_discovery_chance: 0.6,
						next_cycle_cost: { power: 0 },
						spent: { power: 50.3 },
						stop_reason: 'resource_exhausted',
						stop_message: 'Power too low.',
					},
				},
			};
			render(
				<CompleteScanCard action={action} targetName={TARGET_NAME} />
			);
			expect(screen.getByText('Insufficient power')).toBeVisible();
			expect(screen.getByRole('article')).toHaveAttribute(
				'data-warning',
				'true'
			);
			expect(screen.getByText('1h 40m')).toBeVisible();
			expect(screen.getByText('50.3 MJ')).toBeVisible();
			expect(screen.getByText('Leg work')).toBeVisible();
			expect(screen.getByText('50.0').closest('dl')).toHaveTextContent(
				'%'
			);
			expect(screen.queryByText(/chance|kept/i)).not.toBeInTheDocument();
			fireEvent.click(screen.getByRole('button', { name: /Details/ }));
			expect(screen.getByText('Power too low.')).toBeVisible();
			expect(screen.getByText('36').closest('dd')).toHaveTextContent(
				'36/72'
			);
		}
	);

	it('renders failed state with server error message', () => {
		const action: ShipAction<'scan_route'> = {
			...baseAction,
			status: 'failed',
			result: {
				error: {
					code: 'helm.action.failed',
					message: 'Signal lost',
				},
			},
		};
		render(<CompleteScanCard action={action} targetName={TARGET_NAME} />);
		expect(screen.getByText('Signal lost')).toBeVisible();
		expect(
			screen.queryByText('helm.action.failed')
		).not.toBeInTheDocument();
		fireEvent.click(screen.getByRole('button', { name: /Details/ }));
		expect(screen.getByText('Signal lost')).toBeVisible();
		expect(screen.getByText('helm.action.failed')).toBeVisible();
	});

	it('renders failed state with unknown error when none provided', () => {
		const action: ShipAction<'scan_route'> = {
			...baseAction,
			status: 'failed',
			result: {},
		};
		render(<CompleteScanCard action={action} targetName={TARGET_NAME} />);
		expect(screen.getByText('Unknown')).toBeInTheDocument();
	});
});
