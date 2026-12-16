import type { Meta, StoryObj } from '@storybook/react-vite';
import { InstrumentStudy } from '../instrument-study';
import {
	RegisterRing,
	registerReasons,
	registerSources,
} from './register-ring';

const meta = {
	title: 'Indicators/Action Ring',
	parameters: { layout: 'fullscreen', controls: { disable: true } },
} satisfies Meta;
export default meta;
export const Register: StoryObj<typeof meta> = {
	render: () => (
		<InstrumentStudy
			Ring={RegisterRing}
			name="Register"
			reasons={registerReasons}
			sources={registerSources}
		/>
	),
};
