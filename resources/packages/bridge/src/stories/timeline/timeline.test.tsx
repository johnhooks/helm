import { fireEvent, render, screen } from '@testing-library/react';
import { expect, it, vi } from 'vitest';
import { TimelineStudy } from './timeline';

vi.mock('@helm/astrometric/sky', () => ({ Sky: () => null }));

function button(name: RegExp) {
	return screen.getByRole('button', { name });
}

it('shows the last paid check and lets the pilot inspect the earlier peak', () => {
	render(<TimelineStudy />);
	const scan = button(/14:40/);
	expect(scan).toHaveTextContent('50.3 MJ');
	expect(scan).toHaveTextContent('1h 40m');
	expect(scan).toHaveTextContent('7.3%');
	fireEvent.click(scan);
	const slider = screen.getByRole('slider');
	expect(slider).toHaveAttribute('aria-valuetext', 'Check 19, 7.3%');
	fireEvent.change(slider, { target: { value: '12' } });
	expect(slider).toHaveAttribute('aria-valuetext', 'Check 12, 15.4%');
	fireEvent.click(button(/Sirius/));
	expect(screen.queryByRole('slider')).toBeNull();
	expect(button(/Sirius/)).toHaveTextContent('No data');
});

it('keeps the selected attempt between layouts and separates the next chance from the last one', () => {
	render(<TimelineStudy layout="attempts" />);
	fireEvent.click(button(/Attempt 02/));
	fireEvent.click(screen.getByRole('radio', { name: 'Ledger' }));
	expect(button(/14:40/)).toHaveAttribute('aria-expanded', 'true');
	expect(button(/Now/)).toHaveTextContent('18.8%');
	expect(button(/Jump/)).toHaveTextContent('34 MJ');
	expect(button(/Jump/)).toHaveTextContent('Core used');
});

it.each([true, false])(
	'opens the stopped scan from the map after dismissing the growl (%s)',
	(dismiss) => {
		render(<TimelineStudy startOnMap />);
		fireEvent.click(button(/Simulate power loss/));
		expect(screen.getByRole('status')).toHaveTextContent('15.3%');
		if (dismiss) {
			fireEvent.click(button(/Dismiss notification/));
			expect(screen.queryByRole('status')).toBeNull();
		}
		fireEvent.click(button(/Timeline/));
		expect(button(/16:55/)).toHaveAttribute('aria-expanded', 'true');
		expect(screen.getByRole('slider')).toHaveAttribute(
			'aria-valuetext',
			'Check 8, 15.3%'
		);
	}
);
