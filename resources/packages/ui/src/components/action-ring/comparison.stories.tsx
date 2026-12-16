import type { Meta, StoryObj } from '@storybook/react-vite';
import { ActionRing } from './action-ring';
import { continuousReasons, continuousSources } from './continuous-research';
import { FieldRing, fieldReasons, fieldSources } from './field/field-ring';
import {
	RegisterRing,
	registerReasons,
	registerSources,
} from './register/register-ring';
import {
	InstrumentComparison,
	type InstrumentFamily,
} from './instrument-study';

const families: InstrumentFamily[] = [
	{
		name: 'Continuous',
		Ring: ActionRing,
		reasons: continuousReasons,
		sources: continuousSources,
	},
	{
		name: 'Field',
		Ring: FieldRing,
		reasons: fieldReasons,
		sources: fieldSources,
	},
	{
		name: 'Register',
		Ring: RegisterRing,
		reasons: registerReasons,
		sources: registerSources,
	},
];
const meta = {
	title: 'Indicators/Action Ring',
	parameters: { layout: 'fullscreen', controls: { disable: true } },
} satisfies Meta;
export default meta;

export const Compare: StoryObj<typeof meta> = {
	render: () => <InstrumentComparison families={families} />,
};
