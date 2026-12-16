import { render, screen } from '@testing-library/react';
import { expect, it } from 'vitest';
import { SystemGauge } from './system-gauge';

it('connects the dial to its reading and distinguishes empty from unavailable', () => {
	const props = { mount: 'core', label: 'Core life', tone: 'gold' } as const;
	const page = render(<SystemGauge {...props} level={60} />);
	const meter = screen.getByRole('meter', { name: 'Core life' });
	expect(meter).toHaveAttribute('aria-valuenow', '60');
	expect(meter).toHaveTextContent('60%');
	page.rerender(<SystemGauge {...props} level={0} />);
	expect(meter).toHaveAttribute('aria-valuenow', '0');
	page.rerender(<SystemGauge {...props} />);
	expect(screen.queryByRole('meter')).toBeNull();
	expect(screen.getByText('—')).toBeVisible();
});
