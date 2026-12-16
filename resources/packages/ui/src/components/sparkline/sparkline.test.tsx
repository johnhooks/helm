import { render, screen } from '@testing-library/react';
import { expect, it } from 'vitest';
import { Sparkline } from './sparkline';

it('marks the selected sample without stretching the point with the line', () => {
	const props = {
		values: [0, 5, 10],
		maximum: 10,
		label: 'Discovery chance',
	};
	const view = render(<Sparkline {...props} />);
	const marker = screen
		.getByRole('img', { name: props.label })
		.querySelector('circle');
	expect(marker).toHaveAttribute('cx', '100%');
	view.rerender(<Sparkline {...props} index={1} />);
	expect(marker).toHaveAttribute('cx', '50%');
	expect(marker).toHaveAttribute('cy', '50%');
});

it('omits a missing series and centres a single point', () => {
	const view = render(<Sparkline label="Chance" maximum={20} values={[]} />);
	expect(screen.queryByRole('img')).toBeNull();
	view.rerender(<Sparkline label="Chance" maximum={20} values={[3]} />);
	expect(screen.getByRole('img').querySelector('circle')).toHaveAttribute(
		'cx',
		'50%'
	);
});
