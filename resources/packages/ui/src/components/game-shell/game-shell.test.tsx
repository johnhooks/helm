import { TitleBar } from '../title-bar';
import { act, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, expect, it, vi } from 'vitest';
import {
	ActivitySummary,
	GameShell,
	ShipInstrument,
	ActivityNotice,
} from './game-shell';

afterEach(() => vi.useRealTimers());

it('keeps the page title and its status separate from panel headings', () => {
	render(
		<GameShell>
			<TitleBar variant="page" title="Cargo">
				3 units
			</TitleBar>
			<TitleBar title="Storage" />
		</GameShell>
	);
	expect(
		screen.getByRole('heading', { level: 1, name: 'Cargo' })
	).toBeVisible();
	expect(
		screen.getByRole('heading', { level: 2, name: 'Storage' })
	).toBeVisible();
	expect(screen.getByText('3 units')).toBeVisible();
});
it('links the power and fit displays independently without a tab row', () => {
	render(
		<GameShell
			controls={
				<ShipInstrument
					power={38}
					maximum={100}
					systems={(content) => <a href="/systems">{content}</a>}
					loadout={(content) => <a href="/loadout">{content}</a>}
				/>
			}
		>
			Ship log
		</GameShell>
	);
	expect(
		screen.getByRole('link', { name: /Systems.*38 MJ/ })
	).toHaveAttribute('href', '/systems');
	expect(screen.getByRole('link', { name: /Loadout/ })).toHaveAttribute(
		'href',
		'/loadout'
	);
	expect(screen.getByRole('main')).toHaveTextContent('Ship log');
});
it('keeps a completion notice available while focused and supports dismissal', () => {
	vi.useFakeTimers();
	const dismiss = vi.fn();
	render(
		<ActivityNotice onDismiss={dismiss}>
			<a href="/timeline">Arrived at Vega</a>
		</ActivityNotice>
	);
	expect(screen.getByRole('status')).toHaveTextContent('Arrived at Vega');
	fireEvent.focus(screen.getByRole('link'));
	act(() => vi.advanceTimersByTime(15000));
	expect(dismiss).not.toHaveBeenCalled();
	fireEvent.click(
		screen.getByRole('button', { name: 'Dismiss notification' })
	);
	expect(dismiss).toHaveBeenCalledOnce();
});
it('clears unattended notices after the reading interval', () => {
	vi.useFakeTimers();
	const dismiss = vi.fn();
	render(<ActivityNotice onDismiss={dismiss}>Scan complete</ActivityNotice>);
	act(() => vi.advanceTimersByTime(10000));
	expect(dismiss).toHaveBeenCalledOnce();
});
it('keeps action detail and controls available in the map card', () => {
	render(
		<ActivitySummary
			stamp="Draft"
			title="Route scan"
			detail="Vega"
			tone="lilac"
		>
			<a href="/timeline">Review</a>
		</ActivitySummary>
	);
	expect(screen.getByText('Vega')).toBeVisible();
	expect(screen.getByRole('link', { name: 'Review' })).toHaveAttribute(
		'href',
		'/timeline'
	);
});
