import { fireEvent, render, screen } from '@testing-library/react';
import { expect, it, vi } from 'vitest';
import { SegmentedControl } from './segmented-control';

it('keeps the installed label independent of the selected radio and its group stable', () => {
	const options = [
		{ value: 'a', label: 'Standard', status: 'Fitted', detail: '25 m³' },
		{ value: 'b', label: 'Rapid', detail: '35 m³' },
	];
	const onChange = vi.fn();
	const props = { options, onChange, variant: 'list' } as const;
	const { rerender } = render(<SegmentedControl {...props} value="a" />);
	const installed = screen.getByRole('radio', { name: /Standard Fitted 25/ });
	const name = installed.getAttribute('name');
	fireEvent.click(screen.getByText('Rapid'));
	expect(onChange).toHaveBeenCalledWith('b');
	rerender(<SegmentedControl {...props} value="b" />);
	expect(installed).not.toBeChecked();
	expect(
		screen.getByRole('radio', { name: /Rapid 35/, checked: true })
	).toHaveAttribute('name', name);
});
