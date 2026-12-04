import type { Meta, StoryObj } from '@storybook/react-vite';
import { StarArc } from './star-arc';
import { SPECTRAL_CLASSES } from '../star-glyph';

const meta = {
	title: 'Glyphs/StarArc',
	component: StarArc,
	parameters: { layout: 'centered' },
	args: { spectralClass: 'G', diameter: 240, width: 40, height: 96 },
	argTypes: {
		spectralClass: { control: 'select', options: SPECTRAL_CLASSES },
	},
} satisfies Meta<typeof StarArc>;

export default meta;
type Story = StoryObj<typeof meta>;

export const SystemMap: Story = {};
export const DiscoveryStrip: Story = {
	args: { diameter: 180, width: 28, height: 44 },
};
