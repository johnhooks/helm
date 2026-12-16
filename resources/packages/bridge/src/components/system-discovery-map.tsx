import { useEffect, useId, useRef, useState } from 'react';
import { __ } from '@wordpress/i18n';
import type { SystemDiscovery } from '@helm/actions';
import {
	ActionRing,
	type ActionRingProps,
	StarGlyph,
	PlanetGlyph,
	StarArc,
	PLANET_TYPES,
	planetSizeMap,
	PlanetType,
	SpectralClass,
	LcarsTone,
	GlyphSize,
} from '@helm/ui';
import { DiscoveryDetails, DiscoveryPopover } from './discovery-popover';

const compactGlyphPixels: Record<GlyphSize, number> = {
	xxs: 5,
	xs: 8,
	sm: 10,
	md: 14,
	lg: 18,
	xl: 22,
	xxl: 24,
};

export function SystemDiscoveryMap({
	discoveries,
	highlighted,
	starName,
	inline = false,
	spectralClass,
	tone = 'lilac',
	instrument,
}: {
	discoveries: SystemDiscovery[];
	highlighted: ReadonlySet<string>;
	starName: string;
	inline?: boolean;
	spectralClass?: unknown;
	tone?: LcarsTone;
	instrument?: ActionRingProps;
}) {
	const observationId = useId();
	const [inspection, setInspection] = useState<{
		key: string;
		anchor: HTMLButtonElement;
	} | null>(null);
	const closeTimer = useRef<ReturnType<typeof setTimeout>>();
	function cancelClose() {
		clearTimeout(closeTimer.current);
	}
	function scheduleClose() {
		cancelClose();
		closeTimer.current = setTimeout(() => setInspection(null), 150);
	}
	function inspect(key: string, anchor: HTMLButtonElement) {
		cancelClose();
		setInspection({ key, anchor });
	}
	useEffect(() => () => clearTimeout(closeTimer.current), []);
	const bodies = discoveries
		.filter((find) => find.kind === 'planet' || find.kind === 'belt')
		.sort((a, b) => orbit(a) - orbit(b));
	const selected = bodies.find((find) => find.key === inspection?.key);
	const hasNew = discoveries.some((find) => highlighted.has(find.key));
	const spectral = typeof spectralClass === 'string' ? spectralClass[0] : '';
	const knownSpectral = ['O', 'B', 'A', 'F', 'G', 'K', 'M'].includes(
		spectral
	);

	return (
		<div className={`helm-discovery-map helm-tone--${tone}`}>
			{hasNew && (
				<p className="helm-discovery-map__legend">
					{__('Found in this scan', 'helm')}
				</p>
			)}
			<ol
				className="helm-discovery-map__bodies"
				aria-label={__('Known system bodies', 'helm')}
			>
				<li>
					<span className="helm-discovery-map__glyph">
						{instrument ? (
							<>
								<StarGlyph
									spectralClass={
										knownSpectral
											? (spectral as SpectralClass)
											: undefined
									}
									size="md"
								/>
								<ActionRing {...instrument} />
							</>
						) : (
							<StarArc
								spectralClass={
									knownSpectral
										? (spectral as SpectralClass)
										: undefined
								}
								diameter={180}
								width={28}
								height={44}
							/>
						)}
					</span>
					<span className="helm-discovery-map__label">
						{starName}
					</span>
				</li>
				{bodies.map((find) => {
					const isNew = highlighted.has(find.key);
					const label = isNew
						? `${find.label} — ${__('Found in this scan', 'helm')}`
						: find.label;
					const type = glyphType(find);
					const size = planetSizeMap[type];
					const pixels = compactGlyphPixels[size];
					return (
						<li
							key={find.key}
							className={isNew ? 'is-new' : undefined}
						>
							<button
								type="button"
								className="helm-discovery-map__glyph"
								aria-label={label}
								aria-describedby={
									inspection?.key === find.key
										? observationId
										: undefined
								}
								onClick={(event) =>
									inspect(find.key, event.currentTarget)
								}
								onMouseEnter={
									inline
										? undefined
										: (event) =>
												inspect(
													find.key,
													event.currentTarget
												)
								}
								onMouseLeave={
									inline ? undefined : scheduleClose
								}
								onFocus={(event) => {
									cancelClose();
									setInspection({
										key: find.key,
										anchor: event.currentTarget,
									});
								}}
								onBlur={inline ? undefined : scheduleClose}
								onKeyDown={(event) => {
									if (event.key === 'Escape' && inspection) {
										event.stopPropagation();
										cancelClose();
										setInspection(null);
									}
								}}
							>
								<span className="helm-discovery-map__body">
									{find.kind === 'belt' ? (
										<span
											className="helm-discovery-map__belt"
											aria-hidden="true"
										/>
									) : (
										<PlanetGlyph
											size={size}
											style={{
												width: pixels,
												height: pixels,
											}}
											type={type}
											ringed={
												find.details.ringed === 1 ||
												find.details.ringed === 'true'
											}
										/>
									)}
								</span>
							</button>
							<span className="helm-discovery-map__label">
								{find.label}
							</span>
							<small>
								{find.kind === 'belt'
									? `${find.details.inner_au}–${find.details.outer_au}`
									: find.details.orbit_au}{' '}
								AU
							</small>
						</li>
					);
				})}
			</ol>
			{inline && selected && (
				<div className="helm-discovery-popover" id={observationId}>
					<DiscoveryDetails find={selected} />
				</div>
			)}
			{!inline && selected && inspection && (
				<DiscoveryPopover
					id={observationId}
					find={selected}
					anchor={inspection.anchor}
					tone={tone}
					onClose={() => {
						cancelClose();
						setInspection(null);
					}}
					onEnter={cancelClose}
					onLeave={scheduleClose}
				/>
			)}
		</div>
	);
}

function orbit(find: SystemDiscovery): number {
	return (
		Number(
			find.kind === 'belt' ? find.details.inner_au : find.details.orbit_au
		) || 0
	);
}

function glyphType(find: SystemDiscovery): PlanetType {
	const aliases: Record<string, PlanetType> = {
		'super-earth': 'superEarth',
		'gas-giant': 'gasGiant',
		'ice-giant': 'iceGiant',
		'hot-jupiter': 'hotJupiter',
		'mini-neptune': 'iceGiant',
	};
	const type = String(find.details.type);
	return (
		aliases[type] ??
		(PLANET_TYPES.includes(type as PlanetType)
			? (type as PlanetType)
			: 'terrestrial')
	);
}
