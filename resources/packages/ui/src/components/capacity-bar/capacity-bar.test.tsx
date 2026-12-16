import { render, screen } from '@testing-library/react';
import { it, expect } from 'vitest';
import { CapacityBar } from './capacity-bar';

it('describes allocations and leaves the rest of the track available', () => {
	render(
		<CapacityBar
			label="Storage"
			unit="m³"
			max={100}
			segments={[
				{ label: 'Drive', value: 30, tone: 'coral' },
				{ label: 'Core', value: 25, tone: 'gold' },
				{ label: 'Navigation', value: 0 },
			]}
		/>
	);
	const meter = screen.getByRole('meter', { name: 'Storage' });
	expect(meter).toHaveAttribute('aria-valuenow', '55');
	expect(meter).toHaveAttribute(
		'aria-valuetext',
		'55 m³ / 100 m³, Drive 30 m³, Core 25 m³'
	);
	expect(meter.children).toHaveLength(2);
	expect(meter.children[0]).toHaveStyle({ width: '30%' });
	expect(meter.children[1]).toHaveStyle({ width: '25%' });
});

it('bounds the meter and preserves the actual amount when over capacity', () => {
	render(
		<CapacityBar
			label="Storage"
			max={100}
			segments={[{ label: 'Cargo', value: 115 }]}
		/>
	);
	const meter = screen.getByRole('meter');
	expect(meter).toHaveAttribute('aria-valuenow', '100');
	expect(meter).toHaveAttribute('aria-valuetext', '115 / 100, Cargo 115');
});
