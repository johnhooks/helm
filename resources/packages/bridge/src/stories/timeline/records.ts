import type { LcarsTone, RingAction } from '@helm/ui';

// Story-only observations, in percent. A stopped scan has no next check.
// The live result doesn't yet retain the chance of a completed check.
export interface Entry {
	time: string;
	duration: string;
	spent: string;
	kind: RingAction;
	tone: LcarsTone;
	action: string;
	target: string;
	outcome: string;
	state?: 'running' | 'failed' | 'partial';
	primary: [string, string];
	secondary: [string, string];
	facts: [string, string][];
	note: string;
	checks?: number[];
	attempt?: number;
}

export const percent = (value: number) =>
	(value < 0.1 ? value.toFixed(2) : value.toFixed(1)) + '%';

const route = {
	kind: 'scan',
	action: 'Route scan',
	target: 'Tau Ceti',
	tone: 'lilac',
} as const;

const latest = [4.95, 5.47, 6.17, 7.13, 8.51, 10.5, 12.78, 15.34];
const previous = [
	0.97, 1.14, 1.35, 1.64, 2.04, 2.61, 3.42, 4.56, 6.14, 8.33, 11.33, 15.43,
	2.48, 2.8, 3.21, 3.77, 4.57, 5.7, 7.31,
];
const first = [
	0.05, 0.05, 0.05, 0.05, 0.05, 0.05, 0.06, 0.11, 0.19, 0.32, 0.52, 0.81,
	0.17, 0.22, 0.28, 0.37, 0.5, 0.69, 0.96, 1.34, 1.9,
];

function stopped(
	time: string,
	attempt: number,
	checks: number[],
	work: string,
	spent: string,
	duration: string
): Entry {
	return {
		...route,
		time,
		duration,
		spent,
		attempt,
		checks,
		state: 'failed',
		outcome: 'Out of power',
		primary: [percent(checks[checks.length - 1]), 'Last chance'],
		secondary: [work, 'Work kept'],
		facts: [
			['Origin', 'Sol'],
			['Distance', '11.9 ly'],
			['Checks', String(checks.length)],
			['Work needed', '100'],
		],
		note: 'Power ran out before the next check. A retry from Sol keeps the work and starts a new sweep.',
	};
}

export const running: Entry = {
	...route,
	time: 'Now',
	duration: '43 min',
	spent: '17.8 MJ',
	attempt: 3,
	checks: latest,
	state: 'running',
	outcome: 'Next check at 16:55',
	primary: ['18.8%', 'Next chance'],
	secondary: ['2.4 MJ', 'Next cost'],
	facts: [
		['Power left', '1.9 MJ'],
		['Distance', '11.9 ly'],
		['Checks', '8'],
		['Work', '103.8 / 100'],
	],
	note: 'Power is below the next check’s cost. Even at full work, discovery still depends on the sweep.',
};
export const failure = stopped(
	'16:55',
	3,
	latest,
	'103.8',
	'17.8 MJ',
	'45 min'
);
export const retries = [
	stopped('14:40', 2, previous, '83.8', '50.3 MJ', '1h 40m'),
	stopped('10:20', 1, first, '48.0', '56.6 MJ', '1h 50m'),
];

export const history: Entry[] = [
	{
		time: '07:12',
		duration: '1d 6h',
		spent: '34 MJ',
		kind: 'jump',
		tone: 'blue',
		action: 'Jump',
		target: 'Sol',
		outcome: 'Arrived from Alpha Centauri',
		primary: ['8', 'Core used'],
		secondary: ['92', 'Core left'],
		facts: [
			['Distance', '4.37 ly'],
			['Legs', '2'],
			['Core life', '100 → 92'],
		],
		note: 'The ship reached Sol. The route is available for a return jump.',
	},
	{
		time: '23:48',
		duration: '45 min',
		spent: '6.4 MJ',
		kind: 'mine',
		tone: 'gold',
		action: 'Mining',
		target: 'Alpha Centauri B II',
		state: 'partial',
		outcome: 'Hold full',
		primary: ['12 m³', 'Iron ore'],
		secondary: ['0 m³', 'Free space'],
		facts: [
			['Yield', '12 of 16 m³'],
			['Left in deposit', '4 m³'],
		],
		note: 'The ore is in the hold. Free up cargo space before mining the remaining deposit.',
	},
	{
		time: '22:37',
		duration: '1h 15m',
		spent: '18 MJ',
		kind: 'resources',
		tone: 'gold',
		action: 'Resource search',
		target: 'Alpha Centauri B II',
		outcome: 'Iron and nickel located',
		primary: ['2', 'Deposits'],
		secondary: ['23 m³', 'Available'],
		facts: [
			['Iron ore', '16 m³'],
			['Nickel', '7 m³'],
		],
		note: 'Both deposits are available for mining.',
	},
	{
		time: '19:30',
		duration: '27 min',
		spent: '4.6 MJ',
		kind: 'salvage',
		tone: 'teal',
		action: 'Salvage',
		target: 'Alpha Centauri',
		outcome: 'Recovered an ACU Mk I',
		primary: ['1', 'Sensor'],
		secondary: ['72%', 'Condition'],
		facts: [
			['Location', 'Cargo hold'],
			['Slot', 'Sensors'],
		],
		note: 'Compare the recovered sensor with the fitted unit in Loadout.',
	},
	{
		time: '17:05',
		duration: '1h 30m',
		spent: '12 MJ',
		kind: 'survey',
		tone: 'lilac',
		action: 'System survey',
		target: 'Alpha Centauri',
		outcome: 'Three bodies charted',
		primary: ['2', 'Planets'],
		secondary: ['1', 'Moon'],
		facts: [['Survey', 'Complete']],
		note: 'Alpha Centauri B II is now a target for a resource search.',
	},
	{
		...route,
		time: '15:20',
		duration: '1h 20m',
		spent: '27 MJ',
		target: 'Sirius',
		state: 'failed',
		outcome: 'Out of power',
		primary: ['No data', 'Last chance'],
		secondary: ['26.2', 'Work kept'],
		facts: [
			['Origin', 'Alpha Centauri'],
			['Checks', '15'],
		],
		note: 'This older scan has no saved check probabilities. Its work is available for another attempt from Alpha Centauri.',
	},
	{
		...route,
		time: '12:05',
		duration: '2h 10m',
		spent: '61.2 MJ',
		target: 'Sol',
		outcome: 'Route charted',
		primary: ['12.8%', 'Final chance'],
		secondary: ['4.37 ly', 'Distance'],
		facts: [
			['Origin', 'Alpha Centauri'],
			['Waypoints', '1'],
			['Checks', '26'],
		],
		note: 'A route to Sol is available through one waypoint.',
	},
];
