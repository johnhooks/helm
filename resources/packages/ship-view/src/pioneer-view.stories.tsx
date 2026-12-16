import { useState } from 'react';
import type { Meta, StoryObj } from '@storybook/react-vite';
import { PioneerView, type PioneerViewProps } from './pioneer-view';
import type { PioneerMount } from './variants';

const utility = {
	drive: {
		slug: 'dr_505',
		label: 'Drive, DR-505 Standard',
		model: 'DR-505',
		tone: 'coral',
	},
	core: {
		slug: 'epoch_s',
		label: 'Warp core, Epoch-S Standard',
		model: 'Epoch-S',
		tone: 'gold',
	},
	shield: {
		slug: 'aegis_delta',
		label: 'Shields, Aegis Delta',
		model: 'Delta',
		tone: 'teal',
	},
	nav: {
		slug: 'nav_tier_1',
		label: 'Navigation, Nav Computer Tier 1',
		model: 'Tier 1',
		tone: 'blue',
	},
	sensor: {
		slug: 'vrs_mk1',
		label: 'Sensors, VRS Mk I',
		model: 'VRS Mk I',
		tone: 'lilac',
	},
} as const;

function Example(args: PioneerViewProps) {
	const [selected, select] = useState<PioneerMount | undefined>(
		args.selected
	);
	return (
		<div style={{ width: 'min(96vw, 1080px)' }}>
			<PioneerView
				{...args}
				selected={selected}
				onSelect={(key) => select(key === selected ? undefined : key)}
			/>
		</div>
	);
}
const meta = {
	title: 'Display/PioneerView',
	component: PioneerView,
	args: { slots: utility, onSelect: () => {} },
	render: (args) => <Example {...args} />,
} satisfies Meta<typeof PioneerView>;
export default meta;
type Story = StoryObj<typeof meta>;
export const Utility: Story = {};
export const Courier: Story = {
	args: {
		slots: {
			drive: {
				...utility.drive,
				slug: 'dr_705',
				label: 'Drive, DR-705 Boost',
				model: 'DR-705',
			},
			core: {
				...utility.core,
				slug: 'epoch_r',
				label: 'Warp core, Epoch-R Rapid',
				model: 'Epoch-R',
			},
			shield: {
				...utility.shield,
				slug: 'aegis_alpha',
				label: 'Shields, Aegis Alpha',
				model: 'Alpha',
			},
			nav: {
				...utility.nav,
				slug: 'nav_tier_2',
				label: 'Navigation, Nav Computer Tier 2',
				model: 'Tier 2',
			},
			sensor: utility.sensor,
		},
	},
};
export const Survey: Story = {
	args: {
		slots: {
			drive: {
				...utility.drive,
				slug: 'dr_305',
				label: 'Drive, DR-305 Economy',
				model: 'DR-305',
			},
			core: {
				...utility.core,
				slug: 'epoch_e',
				label: 'Warp core, Epoch-E Endurance',
				model: 'Epoch-E',
			},
			shield: {
				...utility.shield,
				slug: 'aegis_eta',
				label: 'Shields, Aegis Eta',
				model: 'Eta',
			},
			nav: {
				...utility.nav,
				slug: 'nav_tier_5',
				label: 'Navigation, Nav Computer Tier 5',
				model: 'Tier 5',
			},
			sensor: {
				...utility.sensor,
				slug: 'dsc_mk1',
				label: 'Sensors, DSC Mk I',
				model: 'DSC Mk I',
			},
		},
	},
};
export const Preview: Story = {
	args: {
		selected: 'core',
		slots: {
			...utility,
			core: {
				...utility.core,
				slug: 'epoch_r',
				label: 'Warp core, Epoch-S Standard, previewing Epoch-R Rapid',
				model: 'Epoch-R',
				preview: true,
			},
		},
	},
};
