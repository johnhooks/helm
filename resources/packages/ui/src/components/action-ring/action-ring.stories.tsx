import type { Meta, StoryObj } from '@storybook/react-vite';
import { ActionRing, ringColors } from './action-ring';
import { continuousReasons, continuousSources } from './continuous-research';
import { InstrumentStudy } from './instrument-study';

const meta = {
	title: 'Indicators/Action Ring',
	component: ActionRing,
	parameters: { layout: 'fullscreen' },
	args: { kind: 'jump', progress: 0.42, paused: false },
	argTypes: {
		kind: { control: 'select', options: Object.keys(ringColors) },
		progress: {
			control: { type: 'range', min: 0, max: 1, step: 0.01 },
			description: 'Measured fraction for route sweep and phase lock.',
		},
		paused: { control: 'boolean' },
	},
} satisfies Meta<typeof ActionRing>;
export default meta;
type Story = StoryObj<typeof meta>;

export const Continuous: Story = {
	parameters: { controls: { disable: true } },
	render: () => (
		<InstrumentStudy
			Ring={ActionRing}
			name="Continuous"
			reasons={continuousReasons}
			sources={continuousSources}
		/>
	),
};

export const Instrument: Story = {
	render: (options) => (
		<div
			className="helm-instrument-study"
			style={{ display: 'grid', placeItems: 'center' }}
		>
			<div
				className="study-star"
				data-kind={options.kind}
				style={{ width: 72, height: 72 }}
			>
				<ActionRing {...options} />
			</div>
		</div>
	),
};
