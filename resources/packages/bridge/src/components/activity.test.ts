import { expect, it } from 'vitest';
import type { ShipAction } from '@helm/actions';
import type { RouteOverlay } from '@helm/astrometric';
import { activity, age } from './activity';

const start = '2026-01-02T12:00:00Z';
const at = (minutes: number) =>
	new Date(Date.parse(start) + minutes * 60000).toISOString();
const path = [
	{ from: 1, to: 5 },
	{ from: 5, to: 8 },
] as RouteOverlay[];
const jump = {
	type: 'jump',
	status: 'running',
	created_at: start,
	updated_at: start,
	deferred_until: at(10),
	params: { route: [32, 88], from_node_id: 1, target_node_id: 8 },
};
function read(action: unknown, minutes: number) {
	return activity(
		action as ShipAction,
		null,
		path,
		(node) => 'N' + node,
		Date.parse(at(minutes))
	);
}
it('holds through overdue time, advancing only on a confirmed leg', () => {
	expect(read(jump, 5)).toMatchObject({
		title: 'Phase lock · Leg 1 / 2',
		detail: 'Aligning with N5',
		progress: 0.5,
	});
	expect(read(jump, 15)).toMatchObject({
		stamp: 'Awaiting update',
		detail: 'Aligning with N5',
		progress: 1,
	});
	const confirmed = {
		...jump,
		deferred_until: at(20),
		result: {
			phases: [{ due_at: at(10), completed_at: at(14) }],
			current_node_id: 5,
		},
	};
	expect(read(confirmed, 15)).toMatchObject({
		detail: 'Aligning with N8',
		progress: 0.5,
	});
	expect(read({ ...confirmed, status: 'failed' }, 17)).toMatchObject({
		title: 'Jump failed · Leg 2',
		detail: '1 / 2 legs complete',
		tone: 'danger',
	});
});
it('caps scan progress at the last server deadline without claiming a discovery', () => {
	const scan = {
		...jump,
		type: 'scan_route',
		params: { source_node_id: 1, target_node_id: 8 },
		result: {
			discovered_edge_ids: [32],
			progress: {
				sweep_started_at: start,
				sweep_seconds: 1200,
				discovery_chance: 0.04,
			},
		},
	};
	expect(read(scan, 9)).toMatchObject({ stamp: 'Next check · 1:00' });
	expect(read(scan, 12)).toMatchObject({
		stamp: 'Next check · 0:00',
		progress: 0.5,
		detail: '1 confirmed leg · Sweep 50% · 4.0% chance',
	});
	expect(read({ ...scan, status: 'partial' }, 15).title).toBe(
		'Partial route · N8'
	);
});
it('reports recorded work and power for a focused search', () => {
	const survey = {
		...jump,
		type: 'survey',
		params: { focus: 'system' },
		result: {
			survey_work: 1.5,
			power_per_hour: 10.2,
			discoveries: [{ kind: 'deposit' }],
		},
	};
	expect(read(survey, 5)).toMatchObject({
		title: 'System scan',
		detail: '1 deposit · 0 wrecks · 10.2 MJ/h',
	});
});
it('ages a private sighting across reloads', () => {
	expect(age(start, Date.parse(at(18)))).toBe('18 min ago');
	expect(age(start, Date.parse(at(1460)))).toBe('1 d ago');
});

it.each([
	['jump', undefined, 'jump', 'sky'],
	['scan_route', undefined, 'transmit', 'lilac'],
	['survey', undefined, 'survey', 'lilac'],
	['survey', 'system', 'resources', 'gold'],
	['mine', undefined, 'mine', 'gold'],
	['salvage', undefined, 'salvage', 'teal'],
])(
	'keeps the %s %s instrument only for live actions',
	(type, focus, instrument, tone) => {
		const action = { ...jump, type, params: { ...jump.params, focus } };
		expect(read(action, 5)).toMatchObject({
			instrument,
			tone,
			paused: false,
		});
		expect(read(action, 10)).toMatchObject({ instrument, paused: true });
		expect(
			read({ ...action, status: 'failed' }, 12).instrument
		).toBeUndefined();
		expect(
			read({ ...action, status: 'fulfilled' }, 12).instrument
		).toBeUndefined();
	}
);

it('never announces a jump after a stopped, empty or incomplete scan', () => {
	const scan = {
		...jump,
		type: 'scan_route',
		params: { source_node_id: 1, target_node_id: 8 },
		status: 'fulfilled',
		result: {
			path: [1],
			discoveries: [],
			progress: {
				stop_message: 'Scan stopped by the player.',
				missed_sweeps: 1,
			},
		},
	};
	expect(read(scan, 60)).toMatchObject({
		title: 'No route found · N8',
		detail: '0 confirmed legs · 1 sweep missed · Scan stopped by the player.',
	});
	const first = { discovered_node_id: 5 };
	expect(read({ ...scan, result: { discoveries: [first] } }, 61).title).toBe(
		'Partial route · N8'
	);
	expect(
		read(
			{
				...scan,
				result: { discoveries: [first, { discovered_node_id: 8 }] },
			},
			62
		)
	).toMatchObject({
		title: 'Route confirmed · N8',
		detail: '2 confirmed legs · Plot a jump',
	});
});

it('uses the confirmed miss count across retunes and distinguishes recovery stops', () => {
	const scan = {
		...jump,
		type: 'scan_route',
		params: { source_node_id: 1, target_node_id: 8 },
		result: { progress: { missed_sweeps: 2, sweep_progress: 0.25 } },
	};
	expect(read(scan, 2).detail).toBe(
		'0 confirmed legs · 2 sweeps missed · Sweep 25%'
	);
	const mine = {
		...jump,
		type: 'mine',
		result: { quantity: 1, spent_power: 2, power_cost: 2 },
	};
	expect(read(mine, 2).detail).toBe(
		'1 unit recovered · 2.0 MJ used · 2.0 MJ/cycle'
	);
	expect(
		read(
			{
				...mine,
				status: 'fulfilled',
				result: { ...mine.result, stop_reason: 'cargo_full' },
			},
			11
		).title
	).toBe('Mining · Cargo full');
});

it.each([
	['jump', { target_node_id: 8, route: [1, 2] }, 'Jump · N8', '2 legs'],
	[
		'scan_route',
		{ target_node_id: 8, intensity: 'fast' },
		'Route scan · N8',
		'fast intensity',
	],
	['survey', { node_id: 1, focus: 'system' }, 'System scan', 'N1'],
	['mine', { node_id: 1 }, 'Mining', 'N1'],
	['salvage', { node_id: 1 }, 'Salvage', 'N1'],
] as const)(
	'summarizes a %s draft before review',
	(type, params, title, detail) => {
		expect(
			activity(
				null,
				{ type, params } as Parameters<typeof activity>[1],
				[],
				(id) => 'N' + id,
				0
			)
		).toMatchObject({ stamp: 'Draft', title, detail });
	}
);

it('does not manufacture totals for unreported search and recovery results', () => {
	for (const type of ['survey', 'mine', 'salvage']) {
		expect(
			read({ ...jump, type, params: { node_id: 1 }, result: null }, 4)
				.detail
		).toBe('N1');
	}
});

it('keeps tiny chances distinct from zero and keeps confirmed legs on a power failure', () => {
	const scan = {
		...jump,
		type: 'scan_route',
		params: { source_node_id: 1, target_node_id: 8 },
		result: {
			discovered_edge_ids: [1],
			progress: { discovery_chance: 0.000003 },
		},
	};
	expect(read(scan, 4).detail).toContain('<0.1% chance');
	expect(
		read(
			{
				...scan,
				status: 'failed',
				result: {
					...scan.result,
					progress: {
						stop_reason: 'resource_exhausted',
						spent: { power: 31 },
					},
				},
			},
			15
		).detail
	).toBe('Insufficient power · 1 confirmed leg · 31.0 MJ used');
});

it('does not subtract a leg when both the path and origin are missing', () => {
	expect(read({ ...jump, type: 'scan_route', result: {} }, 1).detail).toBe(
		'0 confirmed legs'
	);
});

it('does not describe an unparseable update as recent', () => {
	expect(age('invalid', Date.parse(start))).toBe('');
});

it('confirms a path-only scan and never substitutes the map route for its result', () => {
	const scan = {
		...jump,
		type: 'scan_route',
		status: 'fulfilled',
		params: { source_node_id: 1, target_node_id: 8 },
	};
	expect(read({ ...scan, result: { path: [1, 8] } }, 11)).toMatchObject({
		title: 'Route confirmed · N8',
		detail: '1 confirmed leg · Plot a jump',
	});
	for (const result of [
		{ path: [1, 8, 5], discoveries: [{ discovered_node_id: 8 }] },
		{ discovered_edge_ids: [32, 88] },
	]) {
		const summary = activity(
			{ ...scan, result } as ShipAction,
			null,
			path.map((edge) => ({ ...edge, state: 'complete' })),
			(node) => 'N' + node,
			Date.parse(at(11))
		);
		expect(summary.title).toBe('Partial route · N8');
		expect(summary.detail).not.toContain('Plot a jump');
	}
});

it.each(['fulfilled', 'partial'])(
	'reports a player stop for a %s route scan',
	(status) => {
		const scan = {
			...jump,
			type: 'scan_route',
			status,
			params: { source_node_id: 1, target_node_id: 8 },
			result: {
				path: status === 'partial' ? [1, 5] : [1],
				progress: {
					stop_reason: 'player_stopped',
					spent: { power: 2 },
				},
			},
		};
		expect(read(scan, 11)).toMatchObject({
			title: 'Scan stopped · N8',
			detail:
				status === 'partial'
					? '1 confirmed leg · 2.0 MJ used'
					: '0 confirmed legs · 2.0 MJ used',
		});
	}
);
