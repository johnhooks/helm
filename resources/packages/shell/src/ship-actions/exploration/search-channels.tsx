import { gameNow } from '@helm/core';
import { __ } from '@wordpress/i18n';
import { isActive, type ShipAction, type SystemScanQuote } from '@helm/actions';
import { EventTracks, SignalRates } from '@helm/ui';
import { durationReading } from '../utils';
import { flightDate, flightEnd } from '../flight';

type Scan = Partial<SystemScanQuote>;

export function enduranceReading(scan: Scan, sinceCheck = 0) {
	if (scan.sustained) {
		return { value: __('No drain', 'helm') };
	}
	return scan.endurance_seconds === undefined
		? { value: '—' }
		: durationReading(Math.max(0, scan.endurance_seconds - sinceCheck));
}

export function SearchChannels({
	scan,
	active = false,
}: {
	scan: Scan;
	active?: boolean;
}) {
	return (
		<div className="helm-search-channels">
			<SignalRates
				label={__('Search speed', 'helm')}
				active={active}
				channels={[
					{
						label: __('Prospecting', 'helm'),
						tone: 'gold',
						rate: scan.resource_rate,
					},
					{
						label: __('Wreck hunting', 'helm'),
						tone: 'teal',
						rate: scan.salvage_rate,
					},
				]}
			/>
			<small>{__('1× is standard search speed.', 'helm')}</small>
		</div>
	);
}

export function DiscoveryHistory({ action }: { action: ShipAction<'survey'> }) {
	const finds = action.result?.discoveries ?? [];
	const end = isActive(action) ? gameNow() : flightEnd(action).getTime();
	const duration = Math.floor(
		(end - flightDate(action.created_at).getTime()) / 1000
	);
	function events(kind: 'deposit' | 'wreck') {
		return finds.flatMap(
			({ key, kind: type, label, elapsed_seconds: seconds }) =>
				type === kind &&
				seconds !== undefined &&
				seconds >= 0 &&
				seconds <= duration
					? [{ key, seconds, title: label }]
					: []
		);
	}
	const deposits = events('deposit');
	const wrecks = events('wreck');
	if (deposits.length + wrecks.length !== finds.length) {
		return null;
	}
	return (
		<EventTracks
			label={__('Findings by time since scan start', 'helm')}
			duration={duration}
			tracks={[
				{
					label: __('Deposits', 'helm'),
					tone: 'gold',
					events: deposits,
				},
				{ label: __('Wrecks', 'helm'), tone: 'teal', events: wrecks },
			]}
		/>
	);
}
