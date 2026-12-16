import type { SystemStats } from '@helm/types';

/* ----------------------------------------------------------------
 *  Power mode multipliers (mirrors PowerMode.php)
 * --------------------------------------------------------------- */

export const POWER_MODES = {
	efficiency: { output: 0.7, regen: 0.5, decay: 0.0 },
	normal: { output: 1.0, regen: 1.0, decay: 1.0 },
	overdrive: { output: 1.3, regen: 1.3, decay: 2.5 },
} as const;

export type PowerModeKey = keyof typeof POWER_MODES;

export function normalizePowerMode(value: unknown): PowerModeKey {
	return typeof value === 'string' && Object.hasOwn(POWER_MODES, value)
		? (value as PowerModeKey)
		: 'normal';
}

/**
 * Effective system readouts matching PHP Power, Propulsion, and Sensors.
 * Navigation speed input is the drive's unscaled light-years per day.
 */
export function calculateSystemReadouts(stats: SystemStats, mode: string) {
	const power = POWER_MODES[normalizePowerMode(mode)];
	const output = stats.engineering.outputMult * power.output;
	const performance =
		stats.navigation.draw > 0
			? Math.min(1, output / stats.navigation.draw)
			: 1;
	return {
		output,
		drivePerformance: performance,
		driveRange: stats.navigation.range * output * performance,
		speed: stats.navigation.speed * output * performance,
		sensorRange: stats.sensors.range * output,
	};
}

export function remainingAt(
	maximum: number,
	fullAt: string | null,
	rate: number,
	now: number
) {
	const hours = fullAt
		? Math.max(0, (Date.parse(fullAt) - now) / 3600000)
		: 0;
	return Math.max(0, maximum - hours * rate);
}
