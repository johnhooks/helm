import { PioneerView } from '@helm/ship-view';
import {
	Button,
	CapacityBar,
	Readout,
	SegmentedControl,
	SystemGrid,
} from '@helm/ui';
import { useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { partKey, readouts, slots } from './performance';
import type { Slot, Fit, Part } from './performance';
import './ship-loadout.css';

const mounts = {
	nav: {
		tone: 'blue',
		label: 'Navigation',
		name: 'Nav',
	},
	sensor: {
		tone: 'lilac',
		label: 'Sensors',
		name: 'Sensors',
	},
	core: {
		tone: 'gold',
		label: 'Warp core',
		name: 'Core',
	},
	shield: {
		tone: 'teal',
		label: 'Shields',
		name: 'Shields',
	},
	drive: {
		tone: 'coral',
		label: 'Drive',
		name: 'Drive',
	},
} as const;

function shortName(slot: Slot, label: string) {
	if (slot === 'nav') {
		return label.replace('Nav Computer ', '');
	}
	if (slot === 'shield') {
		return label.replace('Aegis ', '');
	}
	if (slot === 'sensor') {
		return label;
	}
	return label.split(' ')[0];
}

type Stats = ReturnType<typeof readouts>;
const readings: [keyof Stats, string, string, Slot][] = [
	['speed', 'Speed', 'LY/D', 'drive'],
	['jump', 'Jump range', 'LY', 'drive'],
	['recharge', 'Recharge', 'MJ/HR', 'core'],
	['sensors', 'Scan range', 'LY', 'sensor'],
	['accuracy', 'Accuracy', '%', 'sensor'],
	['skill', 'Nav skill', '%', 'nav'],
	['efficiency', 'Nav efficiency', '%', 'nav'],
	['shields', 'Shield capacity', '', 'shield'],
	['recovery', 'Shield recovery', '/HR', 'shield'],
];

function Instruments({ current, next }: { current: Stats; next: Stats }) {
	return (
		<SystemGrid columns={3} gap="sm" className="fit-readings">
			{readings.map(([key, label, unit, slot]) => (
				<Readout
					key={key}
					label={label}
					variant="ruled"
					unit={unit}
					value={next[key]}
					previousValue={current[key]}
					precision={unit === '%' ? 1 : 2}
					tone={mounts[slot].tone}
				/>
			))}
		</SystemGrid>
	);
}

export function useSelection(initialSlot?: Slot) {
	const [slot, setSlot] = useState(initialSlot);
	const [choice, setChoice] = useState<string>();
	function select(key?: Slot) {
		setSlot(key);
		setChoice(undefined);
	}
	return { slot, select, choice, setChoice };
}

export function LoadoutDetails({
	selection,
	fitted,
	parts,
	mode,
	volume,
	equipment = 0,
	cargoUsed,
	onSwap,
	blocked,
	pending = false,
}: {
	selection: ReturnType<typeof useSelection>;
	fitted: Fit;
	parts: Part[];
	mode: string;
	volume: number;
	equipment?: number;
	cargoUsed?: number;
	onSwap: (slot: Slot, item: Part) => void | Promise<boolean>;
	blocked?: string;
	pending?: boolean;
}) {
	const selectedSocket = useRef<HTMLButtonElement>(null);
	const { slot, select, choice, setChoice } = selection;
	const mount = slot && mounts[slot];
	const options = parts.filter((item) => item.type === slot);
	const candidate =
		slot &&
		(options.find((item) => partKey(item) === choice) ?? fitted[slot]);
	const changed =
		slot && candidate && partKey(candidate) !== partKey(fitted[slot]);
	const preview = changed ? { ...fitted, [slot]: candidate } : fitted;
	const current = readouts(fitted, mode, volume, equipment);
	const next = changed ? readouts(preview, mode, volume, equipment) : current;
	// The removed component takes the replacement's place in cargo.
	const cargo =
		cargoUsed === undefined ? 0 : cargoUsed + (next.cargo - current.cargo);
	const remaining = next.cargo - cargo;
	const free = Number(remaining.toFixed(2));
	let reason = blocked;
	if (remaining < -1e-8) {
		reason = 'Internal capacity exceeded.';
	} else if (
		changed &&
		candidate.condition !== undefined &&
		candidate.condition <= 0
	) {
		reason = 'This component is depleted.';
	}
	const segments = slots.map((key) => ({
		label: mounts[key].label,
		value: preview[key].footprint,
		tone: mounts[key].tone,
	}));
	function socket(key: Slot) {
		const isPreview = fitted[key] !== preview[key];
		const product = preview[key].label;
		return {
			label:
				`${mounts[key].label}, ${fitted[key].label}` +
				(isPreview ? ', previewing ' + product : ''),
			model: shortName(key, product),
			slug: preview[key].slug,
			preview: isPreview,
			tone: mounts[key].tone,
		};
	}

	function closePreview() {
		setChoice(undefined);
		selectedSocket.current?.focus({ preventScroll: true });
	}

	return (
		<div
			className="fit-layout"
			aria-busy={pending}
			onKeyDownCapture={(event) => {
				if (event.key === 'Escape' && slot && !pending) {
					event.preventDefault();
					event.stopPropagation();
					closePreview();
					if (!changed) {
						select();
					}
				}
			}}
		>
			<div className="fit-field">
				<PioneerView
					selectedRef={selectedSocket}
					selected={slot}
					slots={{
						drive: socket('drive'),
						core: socket('core'),
						shield: socket('shield'),
						nav: socket('nav'),
						sensor: socket('sensor'),
					}}
					onSelect={(key) => {
						if (!pending) {
							select(key === slot ? undefined : key);
						}
					}}
				/>
			</div>
			{slot && mount && candidate && (
				<div className={`fit-rack helm-tone--${mount.tone}`}>
					<div className="fit-picker">
						<h2>{mount.label}</h2>
						{changed && (
							<Button
								variant="ghost"
								disabled={pending}
								onClick={closePreview}
							>
								Discard
							</Button>
						)}
						<Button
							edge="right"
							variant={changed ? 'primary' : 'secondary'}
							disabled={!changed || pending || !!reason}
							onClick={() => {
								const result = onSwap(slot, candidate);
								if (result) {
									result.then(
										(saved) => saved && closePreview()
									);
								} else {
									closePreview();
								}
							}}
						>
							{pending
								? 'Swapping…'
								: 'Swap ' + mount.name.toLowerCase()}
						</Button>
					</div>
					<SegmentedControl
						variant="list"
						tone={mount.tone}
						aria-label={mount.label + ' options'}
						value={partKey(candidate)}
						disabled={pending}
						onChange={setChoice}
						options={options.map((item) => {
							let status;
							if (partKey(item) === partKey(fitted[slot])) {
								status = 'Fitted';
							} else if (item === candidate) {
								status = 'Preview';
							}
							return {
								value: partKey(item),
								label:
									item.inventoryId !== undefined &&
									options.filter(
										(other) => other.slug === item.slug
									).length > 1
										? item.label + ' #' + item.inventoryId
										: item.label,
								status,
								detail:
									(item.condition !== undefined && item.hp
										? Math.round(item.condition * 100) +
										  '% · '
										: '') +
									item.footprint +
									' m³',
							};
						})}
					/>
					{slot === 'core' &&
						typeof candidate.mult_d === 'number' && (
							<p className="fit-note">
								{typeof candidate.mult_c === 'number'
									? __(
											'In Efficiency mode this core can run a System Scan without draining the battery.',
											'helm'
									  )
									: sprintf(
											/* translators: %s is the maximum multiplier on the initial power draw. */
											__(
												'At full depth a System Scan draws %s× its starting power.',
												'helm'
											),
											candidate.mult_d
									  )}
							</p>
						)}
					{options.length === 1 && (
						<p className="fit-note">
							No compatible spares in cargo.
						</p>
					)}
					{typeof candidate.life === 'number' && !!candidate.hp && (
						<p className="fit-note">
							Service life {candidate.life} / {candidate.hp}
						</p>
					)}
					{reason && <p className="fit-note">{reason}</p>}
				</div>
			)}
			<div className="fit-data" aria-live="polite">
				<div className="fit-summary" role="status">
					<h2>{changed ? 'Preview' : 'Fitted'} performance</h2>
					{next.drivePerformance < 1 ? (
						<strong>
							Core limits drive to{' '}
							{Math.round(next.drivePerformance * 100)}%
						</strong>
					) : (
						<span>Full drive output</span>
					)}
				</div>
				<Instruments current={current} next={next} />
			</div>
			<div className="fit-volume" aria-live="polite">
				<span>
					Systems <b>{volume - next.cargo}</b> m³
				</span>
				<CapacityBar
					label="Internal space used"
					max={volume}
					unit="m³"
					segments={[
						...segments,
						{ label: 'Equipment', value: equipment, tone: 'ice' },
						{ label: 'Cargo', value: cargo, tone: 'neutral' },
					]}
				/>
				<span>
					{cargoUsed !== undefined && (
						<>
							Cargo <b>{Number(cargo.toFixed(2))}</b> /{' '}
						</>
					)}
					{cargoUsed === undefined && 'Cargo capacity '}
					<b>{next.cargo}</b> m³{' '}
					{cargoUsed !== undefined && (
						<>
							{' '}
							· <b>{Math.abs(free)}</b> m³{' '}
							{free < 0 ? 'over' : 'free'}
						</>
					)}
					{cargoUsed === undefined &&
						current.cargo !== next.cargo && (
							<em>
								({next.cargo > current.cargo ? '+' : ''}
								{next.cargo - current.cargo})
							</em>
						)}
				</span>
			</div>
		</div>
	);
}
