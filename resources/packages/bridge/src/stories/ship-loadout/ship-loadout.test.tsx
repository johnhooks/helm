import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { ShipLoadout } from './ship-loadout';

function button(name: RegExp) {
	return screen.getByRole('button', { name });
}

function option(name: RegExp) {
	return screen.getByRole('radio', { name });
}

function reading(label: string) {
	return screen.getByText(label).closest('dt')?.nextElementSibling;
}

function cargo() {
	return screen.getByText(/Cargo capacity/);
}

describe('Meridian loadout simulator', () => {
	it('previews the whole fit, applies a swap and resets the ship', () => {
		render(<ShipLoadout initialSlot="drive" />);
		expect(button(/Swap drive/)).toBeDisabled();
		fireEvent.click(option(/DR-705 Boost/));
		expect(button(/Drive, DR-505/)).toHaveTextContent(/^DR-705$/);
		expect(option(/^DR-705 Boost/)).toHaveAccessibleName(/Preview/);
		expect(reading('Jump range')).toHaveTextContent('7 ↘ 3.33 LY');
		expect(reading('Speed')).toHaveTextContent('24 ↗ 32 LY/D');
		expect(cargo()).toHaveTextContent('185 m³');
		expect(
			screen.getByRole('meter', { name: 'Internal space used' })
		).toHaveAttribute('aria-valuenow', '115');
		expect(
			screen.getByText('Core limits drive to 67%')
		).toBeInTheDocument();
		fireEvent.click(button(/Swap drive/));
		expect(button(/Drive, DR-705/)).toHaveAttribute('aria-pressed', 'true');
		expect(option(/^DR-705 Boost/)).toHaveAccessibleName(/Fitted/);
		expect(button(/Swap drive/)).toBeDisabled();
		fireEvent.click(button(/Warp core/));
		fireEvent.click(option(/Epoch-R Rapid/));
		expect(
			screen.getByText('Core limits drive to 73%')
		).toBeInTheDocument();
		expect(cargo()).toHaveTextContent('175 m³');
		fireEvent.click(button(/Reset/));
		expect(button(/Drive, DR-505/)).toHaveAttribute('aria-pressed', 'true');
		expect(cargo()).toHaveTextContent('200 m³');
	});
	it('opens in the overview and lets Escape dismiss the preview before clearing selection', () => {
		render(<ShipLoadout />);
		const socket = button(/Warp core, Epoch-S/);
		expect(socket).toHaveTextContent(/^Epoch-S$/);
		expect(socket).toHaveAttribute('aria-pressed', 'false');
		expect(screen.queryByRole('radio')).toBeNull();
		fireEvent.click(socket);
		expect(socket).toHaveAttribute('aria-pressed', 'true');
		const rapid = option(/^Epoch-R/);
		fireEvent.click(rapid);
		expect(reading('Recharge')).toHaveTextContent('10 ↗ 20 MJ/HR');
		expect(socket).toHaveAccessibleName(/previewing Epoch-R/);
		fireEvent.keyDown(rapid, { key: 'Escape' });
		expect(socket).toHaveFocus();
		expect(button(/Swap core/)).toBeDisabled();
		fireEvent.click(rapid);
		fireEvent.click(button(/Discard/));
		expect(reading('Recharge')).toHaveTextContent(/^10 MJ\/HR$/);
		expect(socket).toHaveAccessibleName('Warp core, Epoch-S Standard');
		expect(cargo()).toHaveTextContent('200 m³');
		fireEvent.keyDown(socket, { key: 'Escape' });
		expect(socket).toHaveAttribute('aria-pressed', 'false');
		expect(screen.queryByRole('radio')).toBeNull();
		fireEvent.click(socket);
		fireEvent.click(socket);
		expect(socket).toHaveAttribute('aria-pressed', 'false');
	});

	it('discards a pending choice when switching sockets', () => {
		render(<ShipLoadout />);
		fireEvent.click(button(/Sensors, VRS/));
		fireEvent.click(option(/ACU Mk I/));
		expect(reading('Scan range')).toHaveTextContent('5 ↘ 3 LY');
		expect(reading('Accuracy')).toHaveTextContent('70 ↗ 85 %');
		expect(cargo()).toHaveTextContent('210 m³');
		fireEvent.click(button(/Shields, Aegis/));
		expect(screen.queryByText('ACU Mk I')).not.toBeInTheDocument();
		expect(cargo()).toHaveTextContent('200 m³');
		fireEvent.click(option(/Aegis Eta/));
		fireEvent.click(button(/Swap shields/));
		fireEvent.click(button(/Navigation, Nav/));
		fireEvent.click(option(/Nav Computer Tier 5/));
		fireEvent.click(button(/Swap nav/));
		expect(reading('Nav efficiency')).toHaveTextContent('100 %');
		expect(reading('Shield capacity')).toHaveTextContent('200');
		expect(button(/Shields, Aegis Eta/)).toBeInTheDocument();
		expect(button(/Navigation, Nav Computer Tier 5/)).toBeInTheDocument();
		expect(button(/Sensors, VRS/)).toBeInTheDocument();
	});
	it('changes fittings on one frame and resets only the chosen preset', () => {
		render(<ShipLoadout />);
		const select = (value: string) => {
			fireEvent.keyDown(screen.getByRole('combobox', { name: 'Fit' }), {
				key: 'ArrowDown',
			});
			fireEvent.click(screen.getByRole('option', { name: value }));
		};
		fireEvent.click(button(/Drive, DR-505/));
		const drive = button(/Drive, DR-505/);
		select('Scout');
		expect(button(/Drive, DR-305/)).toBe(drive);

		expect(button(/Sensors, DSC/)).toBeInTheDocument();
		expect(reading('Jump range')).toHaveTextContent('11 LY');
		fireEvent.click(option(/DR-505 Standard/));
		fireEvent.click(button(/Swap drive/));
		fireEvent.click(option(/^DR-705 Boost/));
		select('Courier');
		expect(button(/Swap drive/)).toBeDisabled();
		expect(button(/Drive, DR-705/)).toBeInTheDocument();
		select('Hauler');
		expect(cargo()).toHaveTextContent('235 m³');
		select('Utility');
		expect(cargo()).toHaveTextContent('200 m³');
		fireEvent.click(button(/Reset/));
		select('Scout');
		expect(button(/Drive, DR-505/)).toBeInTheDocument();
		fireEvent.click(button(/Reset/));
		expect(button(/Drive, DR-305/)).toBeInTheDocument();
	});
});
