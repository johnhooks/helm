import { describe, expect, it } from 'vitest';
import type { ShipAction } from '../store/types';
import { getScanSweep } from './sweep';

const action: ShipAction<'scan_route'> = {
	id: 1,
	ship_post_id: 42,
	type: 'scan_route',
	status: 'running',
	params: { source_node_id: 1, target_node_id: 7 },
	created_at: '2026-02-16T12:00:00Z',
	updated_at: '2026-02-16T12:45:00Z',
	deferred_until: '2026-02-16 12:50:00',
	result: {
		progress: {
			cycle_seconds: 300,
			completed_cycles: 9,
			cycle_number: 10,
			discovery_depth: 0,
			accumulated_work: 36,
			required_work: 72,
			work_progress: 0.5,
			estimated_peak_seconds: 900,
			sweep_started_at: '2026-02-16T12:00:00Z',
			sweep_seconds: 3600,
			sweep_progress: 0.75,
			discovery_chance: 0.034,
			maximum_discovery_chance: 0.3675,
			next_cycle_cost: { power: 1 },
			spent: { power: 9 },
			stop_reason: null,
			stop_message: null,
		},
	},
};

describe('getScanSweep', () => {
	it('uses the hour-long sweep and holds at the next check when it is overdue', () => {
		expect(getScanSweep(action, Date.parse(action.updated_at))).toEqual({
			fraction: 0.75,
			peak: 900,
		});
		expect(
			getScanSweep(action, Date.parse('2026-02-16T13:30:00Z'))
		).toEqual({ fraction: 3000 / 3600, peak: 600 });
	});
	it('retains the recorded sweep without a scheduled check', () => {
		expect(
			getScanSweep({ ...action, deferred_until: null }, Date.now())
		).toEqual({ fraction: 0.75, peak: 900 });
	});
	it('leaves a missing sweep unknown', () => {
		expect(getScanSweep({ ...action, result: null }, Date.now())).toEqual({
			fraction: undefined,
			peak: undefined,
		});
	});
});
