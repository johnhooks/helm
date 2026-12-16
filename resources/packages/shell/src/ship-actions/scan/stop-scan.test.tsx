import { act, fireEvent, render, screen, within } from '@testing-library/react';
import { expect, it, vi } from 'vitest';
import { RealActionStory } from '../story-fixtures/action-store';
import { firstCycleScan, runningScan } from './scan-fixtures';

function confirmStop() {
	const dialog = screen.getByRole('dialog', {
		name: 'Stop route scan to Tau Ceti?',
	});
	fireEvent.click(within(dialog).getByRole('button', { name: 'Stop scan' }));
}

it('shows the current leg work and lets the pilot keep scanning without a request', () => {
	const requestStop = vi.fn();
	render(
		<RealActionStory
			scenario={{
				kind: 'scan_route',
				action: runningScan(),
				requestStop,
			}}
		/>
	);
	const button = screen.getByRole('button', { name: 'Stop scan' });
	fireEvent.click(button);
	const dialog = screen.getByRole('dialog', {
		name: 'Stop route scan to Tau Ceti?',
	});
	expect(
		within(dialog).getByText('Work on this leg').closest('dl')
	).toHaveTextContent('45/60');
	expect(dialog).toHaveTextContent('connections');
	fireEvent.click(
		within(dialog).getByRole('button', { name: 'Keep scanning' })
	);
	expect(screen.queryByRole('dialog')).toBeNull();
	expect(button).toBeEnabled();
	expect(requestStop).not.toHaveBeenCalled();
});

it('keeps the active scan on screen and submits only once until the stop is confirmed', async () => {
	let confirm!: () => void;
	const requestStop = vi.fn(
		() =>
			new Promise<void>((resolve) => {
				confirm = resolve;
			})
	);
	const action = runningScan();
	render(
		<RealActionStory
			scenario={{ kind: 'scan_route', action, requestStop }}
		/>
	);
	const button = screen.getByRole('button', { name: 'Stop scan' });
	fireEvent.click(button);
	expect(requestStop).not.toHaveBeenCalled();
	confirmStop();
	expect(button).toBeDisabled();
	expect(button).toHaveTextContent('Stopping…');
	fireEvent.click(button);
	expect(requestStop).toHaveBeenCalledOnce();
	expect(requestStop).toHaveBeenCalledWith(action.id);
	expect(screen.getByRole('timer')).toBeVisible();
	expect(screen.queryByText('Stopped by player')).toBeNull();
	await act(async () => confirm());
	expect(await screen.findByText('Stopped by player')).toBeVisible();
	expect(screen.queryByRole('timer')).toBeNull();
	expect(screen.queryByRole('button', { name: 'Stop scan' })).toBeNull();
	expect(screen.getByText('50.0 MJ')).toBeVisible();
	fireEvent.click(screen.getByRole('button', { name: /Details/ }));
	expect(screen.getByText('Waypoint #2')).toBeVisible();
	expect(screen.getByText('Scan stopped by the player.')).toBeVisible();
});

it('lets a pending scan retry after a rejected stop without claiming a discovery', async () => {
	const action = {
		...firstCycleScan(),
		status: 'pending' as const,
		deferred_until: null,
	};
	const requestStop = vi
		.fn()
		.mockRejectedValueOnce({
			code: 'helm.action.in_progress',
			message: 'Processing a checkpoint',
			data: { status: 409 },
		})
		.mockResolvedValueOnce(undefined);
	render(
		<RealActionStory
			scenario={{ kind: 'scan_route', action, requestStop }}
		/>
	);
	const button = screen.getByRole('button', { name: 'Stop scan' });
	fireEvent.click(button);
	confirmStop();
	expect(
		await screen.findByText(/Unable to stop the operation/)
	).toBeVisible();
	expect(screen.getByText('Awaiting update')).toBeVisible();
	expect(button).toBeEnabled();
	expect(screen.queryByText('Stopped by player')).toBeNull();
	fireEvent.click(button);
	confirmStop();
	expect(await screen.findByText('Stopped by player')).toBeVisible();
	expect(screen.queryByText(/Unable to stop the operation/)).toBeNull();
	expect(screen.queryByText('Route charted')).toBeNull();
	expect(screen.queryByText('Awaiting update')).toBeNull();
	expect(requestStop).toHaveBeenCalledTimes(2);
});
