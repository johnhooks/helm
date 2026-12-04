import type { Meta, StoryObj } from '@storybook/react-vite';
import type { SystemDiscovery } from '@helm/actions';
import { SystemDiscoveryMap } from '../components/system-discovery-map';
import '../components/system-discoveries.css';

// Small, explicit observations for the production presentation. No game requests.
const planets: [string, number][] = [
	['terrestrial', 0.387],
	['terrestrial', 0.723],
	['terrestrial', 1],
	['terrestrial', 1.524],
	['gas-giant', 5.203],
	['gas-giant', 9.537],
	['ice-giant', 19.19],
	['ice-giant', 30.07],
];
const discoveries: SystemDiscovery[] = [
	...planets.map(([type, orbit], index) => ({
		key: `planet:${index + 1}`,
		kind: 'planet' as const,
		label: `Planet ${index + 1}`,
		details: {
			type,
			orbit_au: orbit,
			...(index === 5 ? { ringed: 1 } : {}),
		},
	})),
	{
		key: 'belt:1',
		kind: 'belt',
		label: 'Asteroid belt 1',
		details: { type: 'rocky', inner_au: 2.1, outer_au: 3.3 },
	},
	{
		key: 'belt:2',
		kind: 'belt',
		label: 'Asteroid belt 2',
		details: { type: 'icy', inner_au: 30, outer_au: 55 },
	},
];
const highlighted = new Set(['planet:6', 'planet:8', 'belt:2']);

function Diagram() {
	return (
		<SystemDiscoveryMap
			discoveries={discoveries}
			highlighted={highlighted}
			starName="Sol"
			spectralClass="G"
		/>
	);
}

const meta = {
	title: 'Exploration/System Discovery Map',
	parameters: {
		layout: 'centered',
		docs: {
			description: {
				component:
					'Production discovery strip: smaller planets, diamond belts, and scan-colored labels. Hover or focus a body for its observation. Bodies wrap to fit the available width.',
			},
		},
	},
	args: { width: 720 },
	argTypes: {
		width: { control: { type: 'range', min: 280, max: 960, step: 20 } },
	},
	decorators: [
		(Story, context) => (
			<div
				style={{
					width: context.args.width,
					maxWidth: 'calc(100vw - 32px)',
					fontFamily: 'var(--helm-ui-font-family)',
					fontSize: 12,
				}}
			>
				<Story />
			</div>
		),
	],
} satisfies Meta<{ width: number }>;
export default meta;
type Story = StoryObj<typeof meta>;
export const CompactStrip: Story = { render: () => <Diagram /> };
export const Narrow: Story = {
	args: { width: 320 },
	render: () => <Diagram />,
};
