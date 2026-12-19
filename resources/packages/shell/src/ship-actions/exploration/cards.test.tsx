import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import { SystemScanCard } from './system-scan-card';
import { MiningCard } from './mining-card';
import { SalvageCard } from './salvage-card';
import {
	miningAction,
	salvageAction,
	scanAction,
	planet,
	failure,
} from './action-fixtures';

const props = { systemName: 'Sol', remaining: 150 };

describe('System action presentation', () => {
	it('shows focused scan checkpoint timing rather than an invented completion percentage', () => {
		const action = scanAction('system');
		const { rerender } = render(
			<SystemScanCard {...props} action={action} />
		);
		expect(screen.getByText('Next check')).toBeVisible();
		expect(screen.getByText('2m 30s')).toBeVisible();
		expect(screen.queryByRole('progressbar')).not.toBeInTheDocument();
		rerender(<SystemScanCard {...props} remaining={0} action={action} />);
		expect(screen.getByText('Awaiting update')).toBeInTheDocument();
		expect(screen.getByText('Scanning')).toBeInTheDocument();
		rerender(
			<SystemScanCard
				{...props}
				action={{
					...action,
					status: 'partial',
					result: {
						...action.result,
						stop_reason: 'power_depleted',
					},
				}}
			/>
		);
		expect(screen.queryByRole('progressbar')).not.toBeInTheDocument();
		expect(screen.getByText('Power depleted')).toBeInTheDocument();
	});

	it('updates cumulative findings without appending duplicate discoveries', () => {
		const action = scanAction('system');
		const { rerender } = render(
			<SystemScanCard {...props} action={action} />
		);
		const next = {
			...action,
			result: {
				...action.result,
				discoveries: [
					...action.result!.discoveries!,
					{
						...planet,
						key: 'deposit:2',
						kind: 'deposit' as const,
						label: 'Iron pocket',
					},
				],
			},
		};
		rerender(<SystemScanCard {...props} action={next} />);
		rerender(<SystemScanCard {...props} action={next} />);
		fireEvent.click(screen.getByRole('button', { name: /^Findings/ }));
		expect(screen.getAllByText('Nickel ore pocket')).toHaveLength(1);
		expect(screen.getAllByText('Iron pocket')).toHaveLength(1);
	});

	it('keeps survey bodies out of the card and opens records through its callback', () => {
		const action = scanAction();
		const onView = vi.fn();
		render(
			<SystemScanCard
				{...props}
				action={action}
				onViewDiscoveries={onView}
			/>
		);
		expect(screen.getByText('New bodies').closest('dl')).toHaveTextContent(
			'2'
		);
		expect(screen.getByText('33.0').closest('dl')).toHaveTextContent(
			'Charted%'
		);
		expect(screen.getByText('12.4').closest('dl')).toHaveTextContent(
			'MJ/HR'
		);
		expect(screen.queryByText('Planet 1')).not.toBeInTheDocument();
		expect(screen.queryByText('Asteroid belt 1')).not.toBeInTheDocument();
		fireEvent.click(
			screen.getByRole('button', { name: 'View system discoveries' })
		);
		expect(onView).toHaveBeenCalledOnce();
	});

	it('distinguishes mining awards, observed reserves, and prepaid energy', () => {
		const action = miningAction();
		render(
			<MiningCard
				{...props}
				action={{
					...action,
					status: 'partial',
					result: { ...action.result, stop_reason: 'cargo_full' },
				}}
			/>
		);
		expect(screen.getByText('Ore').closest('dl')).toHaveTextContent('20');
		expect(screen.getByText('Left').closest('dl')).toHaveTextContent('25');
		expect(screen.getByText('6.0 MJ')).toBeVisible();
		expect(screen.getByText('Cargo full')).toBeInTheDocument();
		expect(screen.queryByRole('progressbar')).not.toBeInTheDocument();
	});

	it('retains awarded equipment beside the standard error on failure', () => {
		const action = salvageAction();
		render(
			<SalvageCard
				{...props}
				action={{
					...action,
					status: 'failed',
					result: { ...action.result, error: failure },
				}}
			/>
		);
		fireEvent.click(
			screen.getByRole('button', { name: /^Recovered modules/ })
		);
		expect(screen.getByText('ACU Mk I')).toBeVisible();
		expect(screen.getByText('Warp drive Mk I')).toBeInTheDocument();
		expect(screen.getByText('helm.action.failed')).toBeInTheDocument();
		expect(screen.queryByRole('progressbar')).not.toBeInTheDocument();
	});
});

it('shows both studies and mixed discoveries on a single scan', () => {
	render(<SystemScanCard {...props} action={scanAction('system')} />);
	expect(screen.getByText('Deposits').closest('dl')).toHaveTextContent('1');
	expect(screen.getByText('Wrecks').closest('dl')).toHaveTextContent('1');
	expect(screen.getByText('Mineral study').closest('dl')).toHaveTextContent(
		'14.30'
	);
	expect(screen.getByText('Wreck study').closest('dl')).toHaveTextContent(
		'8.80'
	);
	fireEvent.click(screen.getByRole('button', { name: /^Findings/ }));
	expect(screen.getByText(/ACU Mk I/)).toBeVisible();
	expect(screen.getByText(/45 units observed/)).toBeVisible();
});

it('warns about the next prepayment without discounting a paid recovery', () => {
	const action = miningAction();
	const { rerender } = render(
		<MiningCard {...props} action={action} powerAtCheck={1} />
	);
	expect(screen.getByText('6.0 MJ')).toBeVisible();
	expect(screen.getByText('Per cycle').closest('dl')).toHaveTextContent(
		'MJ2.0'
	);
	expect(screen.getByText('At recovery').closest('dl')).toHaveTextContent(
		'MJ1.0'
	);
	expect(screen.getByText(/Insufficient power expected/)).toBeVisible();
	rerender(
		<MiningCard {...props} action={action} remaining={0} powerAtCheck={1} />
	);
	expect(screen.queryByText(/Insufficient power expected/)).toBeNull();
	expect(screen.getByText('Awaiting update')).toBeVisible();
});
