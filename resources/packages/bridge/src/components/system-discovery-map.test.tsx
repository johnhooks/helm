import {
	fireEvent,
	render,
	screen,
	waitFor,
	within,
} from '@testing-library/react';
import { expect, it } from 'vitest';
import userEvent from '@testing-library/user-event';
import type { SystemDiscovery } from '@helm/actions';
import { SystemDiscoveryMap } from './system-discovery-map';

const discoveries: SystemDiscovery[] = [
	{
		key: 'outer',
		kind: 'planet',
		label: 'Planet 2',
		details: { type: 'gas-giant', orbit_au: 5.2, ringed: 1 },
		discovered_at: '2026-12-02T12:00:00Z',
	},
	{
		key: 'inner',
		kind: 'planet',
		label: 'Planet 1',
		details: { type: 'terrestrial', orbit_au: 1 },
	},
	{
		key: 'belt',
		kind: 'belt',
		label: 'Asteroid belt 1',
		details: { type: 'rocky', inner_au: 2, outer_au: 3 },
	},
];

it('orders recorded bodies by orbit and distinguishes planetary rings from scan highlights', () => {
	const { container } = render(
		<SystemDiscoveryMap
			discoveries={discoveries}
			highlighted={new Set(['outer'])}
			starName="Sol"
		/>
	);
	const buttons = screen.getAllByRole('button');
	expect(buttons.map((button) => button.getAttribute('aria-label'))).toEqual([
		'Planet 1',
		'Asteroid belt 1',
		'Planet 2 — Found in this scan',
	]);
	expect(buttons[2].closest('li')).toHaveClass('is-new');
	expect(buttons[0].closest('li')).not.toHaveClass('is-new');
	expect(
		buttons[2].querySelector('.helm-planet-glyph--ringed')
	).toBeInTheDocument();
	expect(
		container.querySelectorAll('.helm-discovery-map__marker')
	).toHaveLength(0);
	expect(screen.queryByRole('table')).toBeNull();
});

it('shows an observation on hover and dismisses it after leaving, including after a click', async () => {
	render(
		<SystemDiscoveryMap
			discoveries={discoveries}
			highlighted={new Set()}
			starName="Sol"
		/>
	);
	const planet = screen.getByRole('button', { name: 'Planet 2' });
	fireEvent.mouseEnter(planet);
	fireEvent.click(planet);
	const detail = screen.getByRole('tooltip');
	expect(planet).toHaveAttribute('aria-describedby', detail.id);
	expect(within(detail).getByText('gas giant')).toBeInTheDocument();
	expect(detail).toHaveTextContent('Recorded');
	expect(within(detail).queryByRole('button')).toBeNull();
	fireEvent.mouseLeave(planet);
	await waitFor(() => expect(screen.queryByRole('tooltip')).toBeNull());
	expect(planet).not.toHaveAttribute('aria-describedby');
});

it('exposes observation details on keyboard focus without requiring selection', async () => {
	render(
		<SystemDiscoveryMap
			discoveries={discoveries}
			highlighted={new Set()}
			starName="Sol"
		/>
	);
	const user = userEvent.setup();
	await user.tab();
	await user.tab();
	expect(await screen.findByRole('tooltip')).toHaveTextContent('2–3 AU');
	expect(
		screen.getByRole('button', { name: 'Asteroid belt 1' })
	).toHaveAccessibleDescription(/rocky.*2–3 AU/);
});

it('keeps tapped findings open in the condensed chart until dismissed', async () => {
	render(
		<SystemDiscoveryMap
			inline
			discoveries={discoveries}
			highlighted={new Set()}
			starName="Sol"
		/>
	);
	const planet = screen.getByRole('button', { name: 'Planet 2' });
	fireEvent.click(planet);
	fireEvent.mouseLeave(planet);
	expect(planet).toHaveAccessibleDescription(/gas giant/);
	fireEvent.keyDown(planet, { key: 'Escape' });
	expect(planet).not.toHaveAttribute('aria-describedby');
});
