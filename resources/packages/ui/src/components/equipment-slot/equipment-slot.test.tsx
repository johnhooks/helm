import { fireEvent, render, screen } from '@testing-library/react';
import { it, expect, vi } from 'vitest';
import { EquipmentSlot } from './equipment-slot';

it('keeps the full accessible name when the slot displays a preview', () => {
	const onSelect = vi.fn();
	const label = 'Drive, DR-505 Standard, previewing DR-705 Boost';
	render(
		<EquipmentSlot
			label={label}
			model="DR-705"
			selected
			preview
			icon={<svg />}
			onSelect={onSelect}
		/>
	);
	const slot = screen.getByRole('button', { name: label, pressed: true });
	expect(slot).toHaveTextContent('DR-705');
	expect(slot).toHaveAttribute('data-preview');
	fireEvent.click(slot);
	expect(onSelect).toHaveBeenCalledOnce();
});
