import type { Meta, StoryObj } from '@storybook/react-vite';
import { ShipLoadout } from './ship-loadout';
import { profiles, slots } from './loadout';

const meta = {
	title: 'Bridge/Ship Loadout',
	component: ShipLoadout,
	parameters: {
		layout: 'fullscreen',
		docs: {
			description: {
				component:
					'Drag the Meridian exploration craft to orbit and zoom to inspect the selected system. Select a part on the ship or its model name to compare all 17 products at normal power. Preview a replacement to see how it affects performance and cargo capacity. Swap applies it to this fit. Discard or Escape clears the preview. Select the same part again or press Escape to return to the full ship. Reset restores the selected preset. Changes stay in this story.',
			},
		},
	},
	argTypes: {
		initialSlot: { control: 'select', options: slots },
		initialProfile: { control: 'select', options: profiles },
	},
	args: {
		initialProfile: 'Utility',
	},
	render: (args) => <ShipLoadout key={JSON.stringify(args)} {...args} />,
} satisfies Meta<typeof ShipLoadout>;
export default meta;
export const PioneerFrame: StoryObj<typeof meta> = { name: 'Explorer loadout' };
