import { useState } from 'react';
import type { Meta, StoryObj } from '@storybook/react-vite';
import { presets } from '../stories/ship-loadout/loadout';
import { ShipSystemsPanel } from './ship-systems-card';
const ship = {
	power_max: 100,
	power_full_at: null,
	power_mode: 'normal',
	shields_max: 100,
	shields_full_at: null,
	hull_integrity: 87,
	hull_max: 100,
};
const meta = {
	title: 'Bridge/Ship Systems',
	component: ShipSystemsPanel,
	parameters: { layout: 'fullscreen' },
	args: {
		ship,
		onPowerModeChange: () => {},
		fitted: {
			...presets.Utility,
			core: { ...presets.Utility.core, life: 450, condition: 0.6 },
		},
	},
} satisfies Meta<typeof ShipSystemsPanel>;
export default meta;
type Story = StoryObj<typeof meta>;
export const FullPower: Story = {
	render: function PowerModes(args) {
		const [mode, setMode] = useState(args.ship.power_mode);
		return (
			<ShipSystemsPanel
				{...args}
				ship={{ ...args.ship, power_mode: mode }}
				onPowerModeChange={setMode}
			/>
		);
	},
};
export const Recharging: Story = {
	args: {
		ship: {
			...ship,
			shields_full_at: new Date(Date.now() + 4 * 3600000).toISOString(),
			power_full_at: new Date(Date.now() + 5 * 3600000).toISOString(),
		},
	},
};
export const Exhausted: Story = {
	args: {
		ship: {
			...ship,
			power_full_at: new Date(Date.now() + 10 * 3600000).toISOString(),
		},
	},
};
