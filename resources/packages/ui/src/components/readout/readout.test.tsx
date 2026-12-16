import { render, screen } from '@testing-library/react';
import { it, expect } from 'vitest';
import { Readout } from './readout';

it('compares at display precision and preserves zero as a baseline', () => {
	const props = {
		label: 'Range',
		unit: 'LY',
		variant: 'ruled',
		precision: 1,
	} as const;
	const { rerender } = render(
		<Readout {...props} value={3.333} previousValue={3.31} />
	);
	const reading = screen.getByRole('definition');
	expect(reading).toHaveTextContent(/^3.3 LY$/);
	rerender(<Readout {...props} value={3.333} previousValue={0} />);
	expect(reading).toHaveTextContent('0 ↗ 3.3 LY');
	rerender(<Readout {...props} value={3} previousValue={7} />);
	expect(reading).toHaveTextContent('7 ↘ 3 LY');
});

it('keeps default units beside the label and the maximum with the value', () => {
	render(<Readout label="Power" unit="MJ" value={60} max={100} />);
	expect(screen.getByRole('term')).toHaveTextContent('PowerMJ');
	expect(screen.getByRole('definition')).toHaveTextContent('60/100');
});
