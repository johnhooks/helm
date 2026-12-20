import { afterEach, beforeEach, describe, it, expect, vi } from 'vitest';
import { act, fireEvent, render, screen } from '@testing-library/react';
import type { ShipAction } from '@helm/actions';
import { ActiveScanCard } from './active-scan-card';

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

describe('ActiveScanCard', () => {
	beforeEach(() => {
		vi.useFakeTimers();
		vi.setSystemTime(new Date('2026-02-16T12:00:00Z'));
	});

	afterEach(() => {
		vi.useRealTimers();
	});

	it('renders with null result', () => {
		render(<ActiveScanCard action={baseAction} targetName={TARGET_NAME} />);
		expect(screen.getByText(/Tau Ceti/)).toBeInTheDocument();
	});

	it('reads the backend historical distance in details', () => {
		render(
			<ActiveScanCard
				action={{ ...baseAction, result: { distance_ly: 11.9 } }}
				targetName={TARGET_NAME}
			/>
		);
		fireEvent.click(screen.getByRole('button', { name: /Details/ }));
		expect(screen.getByText('11.9').closest('dl')).toHaveTextContent('LY');
	});

	const progress = {
		cycle_seconds: 420,
		completed_cycles: 5,
		cycle_number: 6,
		discovery_depth: 0,
		accumulated_work: 36,
		required_work: 72,
		work_progress: 0.5,
		estimated_peak_seconds: 4200,
		discovery_chance: 1e-20,
		maximum_discovery_chance: 0.59,
		next_cycle_cost: { power: 1 },
		spent: { power: 5 },
		stop_reason: null,
		stop_message: null,
	};
	const action: ShipAction<'scan_route'> = {
		...baseAction,
		deferred_until: '2026-02-16T12:03:30Z',
		result: { progress },
	};

	it('shows next-check chance separately from work without rounding nonzero chances to zero', () => {
		const { rerender } = render(
			<ActiveScanCard action={action} targetName={TARGET_NAME} />
		);
		expect(screen.getByText('Cycle 6')).toBeVisible();
		expect(screen.getByText('Chance')).toBeVisible();
		expect(screen.getByText('<0.1').closest('dl')).toHaveTextContent('%');
		expect(screen.getByText('50.0').closest('dl')).toHaveTextContent('%');
		expect(screen.getByText('1.0').closest('dl')).toHaveTextContent('MJ');
		expect(screen.getByText('5.0 MJ')).toBeVisible();
		expect(screen.queryByText('Waypoints')).not.toBeInTheDocument();
		expect(screen.queryByRole('progressbar')).not.toBeInTheDocument();
		rerender(
			<ActiveScanCard
				action={{
					...action,
					result: {
						progress: {
							...progress,
							cycle_number: 100,
							discovery_chance: 0.24,
						},
					},
				}}
				targetName={TARGET_NAME}
			/>
		);
		expect(screen.getByText('Cycle 100')).toBeVisible();
		expect(screen.getByText('24.0').closest('dl')).toHaveTextContent('%');
	});

	it('advances only the cycle locally, holds at full, then resets at the next checkpoint', () => {
		const { container, rerender } = render(
			<ActiveScanCard action={action} targetName={TARGET_NAME} />
		);
		const cycle = () =>
			container.querySelector(
				'[data-action="scan"] circle[stroke-dasharray]'
			);
		expect(cycle()).toHaveAttribute('stroke-dasharray', '50 100');
		act(() => vi.advanceTimersByTime(220000));
		expect(cycle()).toHaveAttribute('stroke-dasharray', '100 100');
		expect(screen.getByText('50.0').closest('dl')).toHaveTextContent('%');
		rerender(
			<ActiveScanCard
				action={{
					...action,
					deferred_until: new Date(Date.now() + 420000).toISOString(),
				}}
				targetName={TARGET_NAME}
			/>
		);
		expect(cycle()).toHaveAttribute('stroke-dasharray', '0 100');
	});

	it('keeps the server sweep estimate in details and the check countdown in Now', () => {
		render(<ActiveScanCard action={action} targetName={TARGET_NAME} />);
		expect(screen.getByRole('timer')).toHaveTextContent('3:30');
		fireEvent.click(screen.getByRole('button', { name: /Details/ }));
		expect(screen.getByText('Sweep crest')).toBeVisible();
		expect(screen.getByText('1.2').closest('dl')).toHaveTextContent('HR');
	});

	it('holds the check readings and warning while the worker catches up', () => {
		const { rerender } = render(
			<ActiveScanCard
				action={action}
				targetName={TARGET_NAME}
				powerAtCheck={1}
			/>
		);
		expect(
			screen.queryByText(/Insufficient power/)
		).not.toBeInTheDocument();
		rerender(
			<ActiveScanCard
				action={action}
				targetName={TARGET_NAME}
				powerAtCheck={0.67}
			/>
		);
		expect(screen.getByText('0.67').closest('dl')).toHaveTextContent('MJ');
		expect(screen.getByText(/Insufficient power/)).toBeVisible();
		act(() => vi.advanceTimersByTime(211000));
		expect(screen.getByRole('timer')).toHaveTextContent('0:00');
		expect(screen.getByText(/Insufficient power/)).toBeVisible();
		expect(screen.getByText('Check cost')).toBeVisible();
		expect(screen.getByText('1.0')).toBeVisible();
		expect(screen.getByText('At check')).toBeVisible();
		expect(screen.getByText('0.67')).toBeVisible();
	});

	it('renders countdown when deferred_until is set', () => {
		const pending: ShipAction<'scan_route'> = {
			...baseAction,
			deferred_until: new Date(Date.now() + 1000 * 60 * 30).toISOString(),
		};
		render(<ActiveScanCard action={pending} targetName={TARGET_NAME} />);
		expect(screen.getByText(/Next update/)).toBeInTheDocument();
	});

	it('holds at zero until a new checkpoint arrives', () => {
		const pending: ShipAction<'scan_route'> = {
			...baseAction,
			deferred_until: new Date(Date.now() + 1000).toISOString(),
		};
		const { rerender } = render(
			<ActiveScanCard action={pending} targetName={TARGET_NAME} />
		);
		const timer = screen.getByRole('timer');
		expect(timer).toHaveTextContent('0:01');
		act(() => vi.advanceTimersByTime(2000));
		expect(timer).toHaveTextContent('0:00');
		expect(screen.getByText('Scanning')).toBeInTheDocument();
		rerender(
			<ActiveScanCard
				action={{
					...pending,
					deferred_until: new Date(
						Date.now() + 420_000
					).toISOString(),
				}}
				targetName={TARGET_NAME}
			/>
		);
		expect(timer).toHaveTextContent('7:00');
	});

	it('does not imply total scan progress from a checkpoint', () => {
		const pending: ShipAction<'scan_route'> = {
			...baseAction,
			deferred_until: '2026-02-16T12:30:00Z',
			result: {},
		};
		render(<ActiveScanCard action={pending} targetName={TARGET_NAME} />);
		expect(screen.queryByRole('progressbar')).not.toBeInTheDocument();
	});
});
