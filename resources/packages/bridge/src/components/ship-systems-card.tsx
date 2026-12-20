import { gameNow, gameSpeed } from '@helm/core';
import { useEffect, useState } from 'react';
import { Link } from '@tanstack/react-router';
import { useDispatch, useSelect } from '@wordpress/data';
import { __ } from '@wordpress/i18n';
import {
	normalizePowerMode,
	remainingAt,
	POWER_MODES,
	calculateSystemReadouts,
} from '@helm/formulas';
import type { ShipState } from '@helm/types';
import { store, useShip, systemStats } from '@helm/ships';
import { useErrorModal } from '@helm/shell';
import {
	TitleBar,
	ShipInstrument,
	SystemGauge,
	SystemCell,
	StackIndicator,
	Readout,
	ProgressBar,
	SegmentedControl,
	SystemGrid,
} from '@helm/ui';
import type { LcarsTone } from '@helm/ui';
import type { Fit, Slot } from './ship-loadout/performance';
import './ship-systems-card.css';

const MODE_OPTIONS = [
	{ value: 'efficiency', label: __('Efficiency', 'helm') },
	{ value: 'normal', label: __('Normal', 'helm') },
	{ value: 'overdrive', label: __('Overdrive', 'helm') },
];

type Vitals = Pick<
	ShipState,
	| 'power_mode'
	| 'power_full_at'
	| 'power_max'
	| 'shields_full_at'
	| 'shields_max'
	| 'hull_integrity'
	| 'hull_max'
>;

function usePower(ship: Vitals, rate: number) {
	const [now, setNow] = useState(gameNow);
	useEffect(() => {
		const timer = setInterval(
			() => setNow(gameNow()),
			gameSpeed() > 1 ? 1000 : 5000
		);
		return () => clearInterval(timer);
	}, []);
	const recharge =
		rate * POWER_MODES[normalizePowerMode(ship.power_mode)].regen;
	return {
		now,
		recharge,
		power: remainingAt(ship.power_max, ship.power_full_at, recharge, now),
	};
}

export function ShipLinks() {
	const { shipId, ship } = useShip();
	const rate = useSelect(
		(select) =>
			select(store).getSystemStats(shipId).engineering.rechargeRate,
		[shipId]
	);
	const { power } = usePower(ship, rate);
	return (
		<ShipInstrument
			power={power}
			maximum={ship.power_max}
			systems={(content) => (
				<Link to="/systems" search={true}>
					{content}
				</Link>
			)}
			loadout={(content) => (
				<Link to="/loadout" search={true}>
					{content}
				</Link>
			)}
		/>
	);
}

export function ShipSystemsCard() {
	const { shipId, ship, systems } = useShip();
	const { patchShip } = useDispatch(store);
	const [ErrorModal, openErrorModal] = useErrorModal();
	const products = useSelect(
		(select) => select(store).getShipWithLoadout(shipId).products,
		[shipId]
	);
	const isSubmitting = useSelect(
		(select) =>
			select(store).isSubmitting() ||
			!!select(store).getLoadout()?.saving,
		[]
	);
	const fitted = {} as Fit;
	for (const item of systems) {
		const slot = item.slot as Slot;
		if (Object.hasOwn(products, slot)) {
			fitted[slot] = {
				...products[slot],
				condition: item.condition,
				life: item.life,
			};
		}
	}
	return (
		<>
			<ShipSystemsPanel
				ship={ship}
				fitted={fitted}
				isSubmitting={isSubmitting}
				onPowerModeChange={async (value) => {
					const error = await patchShip(shipId, {
						power_mode: value,
					});
					if (error) {
						openErrorModal(error);
					}
				}}
			/>
			{ErrorModal}
		</>
	);
}

function Level({
	label,
	value,
	max,
	tone,
	unit,
}: {
	label: string;
	value: number;
	max: number;
	tone: LcarsTone;
	unit?: string;
}) {
	return (
		<div className="helm-systems__level">
			<Readout
				label={label}
				value={value.toFixed(1)}
				max={max}
				unit={unit}
				tone={tone}
			/>
			<ProgressBar
				size="sm"
				tone={tone}
				label={label}
				value={value}
				max={max || 1}
			/>
		</div>
	);
}

function Reading({
	label,
	value,
	unit,
	peak,
	tone,
}: {
	label: string;
	value: string | number;
	unit: string;
	peak?: number;
	tone: LcarsTone;
}) {
	const percent =
		typeof value === 'number' && peak && peak > 0
			? Math.round((value * 100) / peak)
			: undefined;
	return (
		<div className="helm-systems__reading">
			{percent !== undefined && (
				<span
					role="meter"
					aria-label={label + ' relative to Overdrive'}
					aria-valuemin={0}
					aria-valuemax={100}
					aria-valuenow={percent}
					title={percent + '% of Overdrive'}
				>
					<StackIndicator
						size="sm"
						tone={tone}
						segments={8}
						level={percent}
					/>
				</span>
			)}
			<Readout
				label={label}
				variant="ruled"
				tone={tone}
				value={value}
				unit={unit}
			/>
		</div>
	);
}

export function ShipSystemsPanel({
	ship,
	fitted,
	isSubmitting = false,
	onPowerModeChange,
}: {
	ship: Vitals;
	fitted: Fit;
	isSubmitting?: boolean;
	onPowerModeChange: (value: string) => void;
}) {
	const mode = normalizePowerMode(ship.power_mode);
	const stats = systemStats(fitted);
	const { now, power, recharge } = usePower(
		ship,
		stats.engineering.rechargeRate
	);
	const effective = calculateSystemReadouts(stats, mode);
	const recovery = fitted.shield.rate ?? 0;
	const shields = remainingAt(
		ship.shields_max,
		ship.shields_full_at,
		recovery,
		now
	);
	const peak = calculateSystemReadouts(stats, 'overdrive');
	const peakRecharge =
		stats.engineering.rechargeRate * POWER_MODES.overdrive.regen;
	const rows: {
		slot: Slot;
		label: string;
		tone: LcarsTone;
		dial: string;
		level?: number;
		readings: [string, number | string, string, number?][];
	}[] = [
		{
			slot: 'core',
			label: 'Engineering',
			tone: 'gold',
			dial: 'Core life',
			level:
				typeof fitted.core.life === 'number' &&
				typeof fitted.core.condition === 'number'
					? fitted.core.condition * 100
					: undefined,
			readings: [
				['Recharge', recharge, 'MJ/HR', peakRecharge],
				['Output', effective.output, '×', peak.output],
				['Core life', fitted.core.life ?? '—', 'LY'],
			],
		},
		{
			slot: 'drive',
			label: 'Propulsion',
			tone: 'coral',
			dial: 'Drive output',
			level: effective.drivePerformance * 100,
			readings: [
				['Jump range', effective.driveRange, 'LY', peak.driveRange],
				['Speed', effective.speed, 'LY/D', peak.speed],
				['Drive draw', stats.navigation.draw, '×'],
			],
		},
		{
			slot: 'sensor',
			label: 'Sensors',
			tone: 'lilac',
			dial: 'Accuracy',
			level:
				typeof fitted.sensor.chance === 'number'
					? stats.sensors.discovery
					: undefined,
			readings: [
				['Scan range', effective.sensorRange, 'LY', peak.sensorRange],
				['Survey time', stats.sensors.scanDuration, '×'],
			],
		},
		{
			slot: 'nav',
			label: 'Navigation',
			tone: 'blue',
			dial: 'Efficiency',
			level:
				typeof fitted.nav.mult_b === 'number'
					? fitted.nav.mult_b * 100
					: undefined,
			readings: [['Skill', (fitted.nav.mult_a ?? 0) * 100, '%']],
		},
		{
			slot: 'shield',
			label: 'Shields',
			tone: 'teal',
			dial: 'Charge',
			level:
				ship.shields_max > 0
					? (shields * 100) / ship.shields_max
					: undefined,
			readings: [
				['Recovery', recovery, '/HR'],
				['Capacity', ship.shields_max, ''],
			],
		},
	];
	return (
		<section className="helm-systems">
			<TitleBar variant="page" title={__('Ship systems', 'helm')}>
				<div className="helm-systems__mode">
					<span>Power mode</span>
					<SegmentedControl
						options={MODE_OPTIONS}
						value={mode}
						onChange={onPowerModeChange}
						disabled={isSubmitting}
						size="sm"
						tone="neutral"
						aria-label="Power mode"
					/>
				</div>
			</TitleBar>
			<SystemGrid columns={3} gap="lg" className="helm-systems__levels">
				<Level
					label="Power"
					value={power}
					max={ship.power_max}
					tone={power < ship.power_max * 0.2 ? 'coral' : 'gold'}
					unit="MJ"
				/>
				<Level
					label="Hull"
					value={ship.hull_integrity}
					max={ship.hull_max}
					tone="blue"
				/>
				<Level
					label="Shields"
					value={shields}
					max={ship.shields_max}
					tone="teal"
				/>
			</SystemGrid>
			<div className="helm-systems__key">
				<StackIndicator
					size="sm"
					segments={5}
					level={60}
					tone="neutral"
				/>
				<span>Bars show performance relative to Overdrive</span>
			</div>
			{rows.map(({ slot, label, tone, readings, dial, level }) => (
				<section
					key={slot}
					className={`helm-systems__row helm-tone--${tone}`}
				>
					<SystemCell
						className="helm-systems__identity"
						indicator={
							<SystemGauge
								mount={slot}
								label={dial}
								tone={tone}
								level={level}
							/>
						}
					>
						<h2>{label}</h2>
						<span>{fitted[slot].label}</span>
						<small>{dial}</small>
					</SystemCell>
					<SystemGrid
						columns={3}
						gap="sm"
						className="helm-systems__readings"
					>
						{readings.map(([name, value, unit, max]) => (
							<Reading
								key={name}
								label={name}
								value={value}
								unit={unit}
								peak={max}
								tone={tone}
							/>
						))}
					</SystemGrid>
				</section>
			))}
		</section>
	);
}
