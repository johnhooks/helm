import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { expect, it, vi } from 'vitest';
import {
	FlightEntry,
	FlightReadings,
	FlightSummary,
	type FlightEntryProps,
} from './flight-log';

const entry = {
	kind: 'scan',
	tone: 'lilac',
	action: 'Route scan',
	target: 'Tau Ceti',
	time: '14:18',
	outcome: 'Out of power',
} satisfies FlightEntryProps;

it('shows costs and warnings independently of the lazy disclosure', async () => {
	const user = userEvent.setup();
	const retry = vi.fn();
	render(
		<FlightEntry
			{...entry}
			duration="12m"
			power="0 MJ"
			readings={[{ label: 'Checks', value: 0 }]}
			alert="Cannot resume"
			warning
			controls={<button onClick={retry}>Retry</button>}
		>
			<FlightReadings
				readings={[{ label: 'Distance', value: 9, unit: 'LY' }]}
			/>
		</FlightEntry>
	);
	expect(screen.getByText('Cannot resume')).toBeVisible();
	expect(screen.getByText('12m')).toBeVisible();
	expect(screen.getByText('0 MJ')).toBeVisible();
	expect(screen.getByText('0')).toBeVisible();
	const toggle = screen.getByRole('button', {
		name: /Details, Route scan, Tau Ceti/,
	});
	await user.click(screen.getByRole('button', { name: 'Retry' }));
	expect(retry).toHaveBeenCalledOnce();
	expect(toggle).toHaveAttribute('aria-expanded', 'false');
	expect(screen.queryByText('9')).toBeNull();
	await user.click(toggle);
	expect(toggle).toHaveAttribute('aria-expanded', 'true');
	expect(
		document.getElementById(toggle.getAttribute('aria-controls')!)
	).toContainElement(screen.getByText('9'));
	await user.keyboard('{Enter}');
	expect(screen.queryByText('9')).toBeNull();
});

it('omits absent readings and controls when there is nothing to expand', () => {
	render(<FlightEntry {...entry} active timing="Next check in 4m" />);
	expect(screen.getByText('Next check in 4m')).toBeVisible();
	expect(screen.queryByRole('button')).toBeNull();
	expect(screen.queryByText('Power spent')).toBeNull();
	expect(screen.queryByRole('definition')).toBeNull();
});

it('leaves notification navigation to the surrounding link', () => {
	render(
		<a href="#timeline">
			<FlightSummary
				kind="jump"
				tone="sky"
				title="Vega"
				stamp="Jump"
				detail="Arrived"
			/>
		</a>
	);
	expect(
		screen.getByRole('link', { name: 'Jump Vega Arrived' })
	).toHaveAttribute('href', '#timeline');
	expect(screen.queryByRole('button')).toBeNull();
});

it('keeps the cycle and sweep independent and freezes the dial while awaiting a result', () => {
	const { container, rerender } = render(
		<FlightEntry {...entry} active progress={0.25} sweep={0.6} />
	);
	const ring = container.querySelector('.helm-action-ring');
	expect(screen.getByText('Sweep 60%')).toBeVisible();
	expect(ring?.querySelector('[stroke-dasharray]')).toHaveAttribute(
		'stroke-dasharray',
		'25 100'
	);
	expect(ring).toHaveAttribute('data-paused', 'false');
	rerender(
		<FlightEntry {...entry} active paused progress={1} sweep={1.02} />
	);
	expect(screen.getByText('Sweep 100%')).toBeVisible();
	expect(ring).toHaveAttribute('data-paused', 'true');
	expect(screen.getByRole('article')).toHaveAttribute('data-active', 'true');
	rerender(<FlightEntry {...entry} active progress={0.25} />);
	expect(screen.queryByText(/Sweep/)).toBeNull();
});

it('uses the shared readout formatting and tones for action stats', () => {
	render(
		<FlightEntry
			{...entry}
			active
			readings={[
				{ label: 'Distance', value: 4.567, precision: 1, unit: 'LY' },
				{ label: 'At check', value: 0, tone: 'danger' },
			]}
		/>
	);
	const distance = screen.getByText('Distance').closest('dl');
	expect(distance).toHaveClass('helm-readout--md', 'helm-tone--lilac');
	expect(screen.getByText('LY').closest('dt')).toHaveTextContent('Distance');
	expect(screen.getByText('4.6').closest('dd')).toHaveTextContent(/^4\.6$/);
	expect(screen.getByText('At check').closest('dl')).toHaveClass(
		'helm-tone--danger'
	);
});
