import { render, screen } from '@testing-library/react';
import { expect, it } from 'vitest';
import { EventTracks, SignalRates } from './signal-tracks';

it('keeps a common reference and distinguishes zero from unknown speed', () => {
	render(
		<SignalRates
			label="Speed"
			channels={[
				{ label: 'Prospecting', tone: 'gold', rate: 0 },
				{ label: 'Wreck hunting', tone: 'teal' },
			]}
		/>
	);
	expect(screen.getByText('Prospecting').closest('dl')).toHaveTextContent(
		'0'
	);
	expect(screen.getByText('Wreck hunting').closest('dl')).toHaveTextContent(
		'—'
	);
	expect(screen.queryByRole('progressbar')).toBeNull();
});

it('places discoveries at their own time on the same scale across tracks', () => {
	render(
		<EventTracks
			label="History"
			duration={7200}
			tracks={[
				{
					label: 'Deposits',
					tone: 'gold',
					events: [{ key: 'a', seconds: 1800, title: 'Iron' }],
				},
				{
					label: 'Wrecks',
					tone: 'teal',
					events: [{ key: 'b', seconds: 5400, title: 'Derelict' }],
				},
			]}
		/>
	);
	expect(screen.getByTitle('Iron · 30m')).toHaveStyle({ left: '25%' });
	expect(screen.getByTitle('Derelict · 1h 30m')).toHaveStyle({ left: '75%' });
});
