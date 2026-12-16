import type { Meta, StoryObj } from '@storybook/react-vite';
import { InstrumentStudy } from '../instrument-study';
import { FieldRing, fieldReasons, fieldSources } from './field-ring';

const meta = {
	title: 'Indicators/Action Ring',
	parameters: { layout: 'fullscreen', controls: { disable: true } },
} satisfies Meta;
export default meta;
type Story = StoryObj<typeof meta>;

export const Field: Story = {
	render: () => (
		<InstrumentStudy
			Ring={FieldRing}
			name="Field"
			reasons={fieldReasons}
			sources={fieldSources}
		/>
	),
};
