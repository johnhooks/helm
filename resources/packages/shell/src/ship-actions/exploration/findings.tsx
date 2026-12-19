import { __, sprintf } from '@wordpress/i18n';
import type { SystemDiscovery } from '@helm/actions';
import { Disclosure, formatTime } from '@helm/ui';
import type { ReactNode } from 'react';

function Finding({ find }: { find: SystemDiscovery }) {
	const details = find.details;
	let observation: ReactNode;
	if (find.kind === 'planet') {
		observation = (
			<>
				{String(details.type ?? '').replaceAll('_', ' ')}
				{typeof details.orbit_au === 'number' &&
					` · ${details.orbit_au} AU`}
			</>
		);
	}
	if (find.kind === 'belt') {
		observation = (
			<>
				{__('Asteroid belt', 'helm')}
				{typeof details.inner_au === 'number' &&
					` · ${details.inner_au}–${details.outer_au} AU`}
			</>
		);
	}
	if (find.kind === 'deposit') {
		observation =
			typeof details.remaining_units === 'number'
				? sprintf(
						// translators: %d is the observed number of resource units remaining.
						__('%d units observed remaining', 'helm'),
						details.remaining_units
				  )
				: __('Resource deposit recorded', 'helm');
	}
	if (find.kind === 'wreck') {
		observation = (
			<>
				{details.module && <>{details.module} · </>}
				{details.status === 'stripped'
					? __('Stripped when observed', 'helm')
					: __('Wreck recorded', 'helm')}
			</>
		);
	}
	return (
		<li className={find.kind === 'wreck' ? 'helm-tone--teal' : undefined}>
			<strong>
				{find.label}{' '}
				{find.elapsed_seconds !== undefined && (
					<small>+{formatTime(find.elapsed_seconds)}</small>
				)}
			</strong>
			{observation && <small>{observation}</small>}
		</li>
	);
}

export function Findings({ finds }: { finds: SystemDiscovery[] }) {
	if (!finds.length) {
		return null;
	}
	return (
		<div>
			<ul className="helm-exploration-card__findings">
				{finds.slice(0, 3).map((find) => (
					<Finding key={find.key} find={find} />
				))}
			</ul>
			{finds.length > 3 && (
				<Disclosure
					label={sprintf(
						// translators: %d is the number of additional discoveries.
						__('More findings (%d)', 'helm'),
						finds.length - 3
					)}
				>
					<ul className="helm-exploration-card__findings">
						{finds.slice(3).map((find) => (
							<Finding key={find.key} find={find} />
						))}
					</ul>
				</Disclosure>
			)}
		</div>
	);
}
