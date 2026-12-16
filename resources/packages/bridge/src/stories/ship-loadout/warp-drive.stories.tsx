import type { Meta, StoryObj } from '@storybook/react-vite';
import { WarpPreview } from '@helm/ship-view/preview';
import { ShipLoadout } from './ship-loadout';

const meta = {
	title: 'Bridge/Ship Loadout',
	parameters: { layout: 'fullscreen' },
	render: () => (
		<WarpPreview>
			<ShipLoadout />
		</WarpPreview>
	),
} satisfies Meta;

export default meta;
export const Meridian: StoryObj<typeof meta> = {};
