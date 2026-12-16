import type { Meta, StoryObj } from '@storybook/react-vite';
import { CargoManifest } from '../components/ship-cargo';

const meta = {
	title: 'Bridge/Cargo',
	component: CargoManifest,
	parameters: { layout: 'fullscreen' },
	args: { retry: () => {} },
} satisfies Meta<typeof CargoManifest>;
export default meta;
type Story = StoryObj<typeof meta>;

export const Manifest: Story = {
	args: {
		items: [
			{ inventory_id: 1, label: 'Nickel ore', quantity: 18, life: null },
			{
				inventory_id: 2,
				label: 'DR-505 Standard',
				quantity: 1,
				life: null,
			},
			{
				inventory_id: 3,
				label: 'Epoch-S Standard',
				quantity: 1,
				life: 740,
			},
		],
	},
};
export const Empty: Story = { args: { items: [] } };
export const Loading: Story = {};
export const Failed: Story = { args: { error: 'Unable to load cargo.' } };
