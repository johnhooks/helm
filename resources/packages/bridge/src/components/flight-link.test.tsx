import type { ReactNode } from 'react';
import { fireEvent, render, screen } from '@testing-library/react';
import { expect, it, vi } from 'vitest';
import type { ShipAction } from '@helm/actions';
import { FlightLink } from './flight-link';
import { activity } from './activity';

vi.mock('@tanstack/react-router', () => ({
	Link: ({ to, children }: { to: string; children: ReactNode }) => (
		<a href={to}>{children}</a>
	),
}));

function link(status: ShipAction['status'], id = 8, noticeOnly = false) {
	const action: ShipAction<'mine'> = {
		id,
		ship_post_id: 42,
		type: 'mine',
		status,
		created_at: '2026-12-02T10:00:00Z',
		updated_at: '2026-12-02T10:05:00Z',
		deferred_until: null,
		params: { node_id: 1, discovery_key: 'deposit' },
		result: { quantity: 3, spent_power: 4, stop_reason: 'cargo_full' },
	};
	const summary = activity(action, null, [], () => 'Sol', Date.now());
	return (
		<FlightLink noticeOnly={noticeOnly} action={action} summary={summary} />
	);
}
it('announces a terminal transition once and keeps the map link after dismissal', () => {
	const { rerender } = render(link('fulfilled'));
	expect(screen.queryByRole('status')).toBeNull();
	rerender(link('running', 9));
	rerender(link('partial', 9));
	expect(screen.getByRole('status')).toHaveTextContent('Cargo full');
	expect(screen.getByRole('link')).toHaveAttribute('href', '/timeline');
	fireEvent.click(
		screen.getByRole('button', { name: 'Dismiss notification' })
	);
	rerender(link('partial', 9));
	expect(screen.queryByRole('status')).toBeNull();
	expect(screen.getByRole('link')).toHaveTextContent('3 units recovered');
});

it('ignores unrelated history and clears the transient notice when new work starts', () => {
	const { rerender } = render(link('running', 7, true));
	rerender(link('fulfilled', 8, true));
	expect(screen.queryByRole('link')).toBeNull();
	rerender(link('pending', 9, true));
	rerender(link('failed', 9, true));
	expect(screen.getByRole('status')).toHaveTextContent('Failed');
	rerender(link('running', 10, true));
	expect(screen.queryByRole('status')).toBeNull();
	expect(screen.queryByRole('link')).toBeNull();
});
