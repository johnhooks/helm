import { __ } from '@wordpress/i18n';
import type { SystemDiscovery } from '@helm/actions';
import { HoverPopover } from '@helm/ui';
import type { LcarsTone } from '@helm/ui';
import { recordedTime } from './system-discovery-details';

export function DiscoveryPopover({
	id,
	find,
	anchor,
	tone,
	onClose,
	onEnter,
	onLeave,
}: {
	id: string;
	find: SystemDiscovery;
	anchor: HTMLButtonElement;
	tone: LcarsTone;
	onClose: () => void;
	onEnter: () => void;
	onLeave: () => void;
}) {
	return (
		<HoverPopover
			id={id}
			anchor={anchor}
			tone={tone}
			onClose={onClose}
			onEnter={onEnter}
			onLeave={onLeave}
			className="helm-discovery-popover"
		>
			<DiscoveryDetails find={find} />
		</HoverPopover>
	);
}

export function DiscoveryDetails({ find }: { find: SystemDiscovery }) {
	return (
		<>
			<header>
				<strong>{find.label}</strong>
			</header>
			<dl>
				{find.details.type && (
					<>
						<dt>{__('Type', 'helm')}</dt>
						<dd>
							{String(find.details.type).replaceAll('-', ' ')}
						</dd>
					</>
				)}
				<dt>{__('Orbit', 'helm')}</dt>
				<dd>
					{find.kind === 'belt'
						? `${find.details.inner_au}–${find.details.outer_au}`
						: find.details.orbit_au}{' '}
					AU
				</dd>
				{(find.details.ringed === 1 ||
					find.details.ringed === 'true') && (
					<>
						<dt>{__('Rings', 'helm')}</dt>
						<dd>{__('Present', 'helm')}</dd>
					</>
				)}
				{find.discovered_at && (
					<>
						<dt>{__('Recorded', 'helm')}</dt>
						<dd>{recordedTime(find.discovered_at)}</dd>
					</>
				)}
			</dl>
		</>
	);
}
