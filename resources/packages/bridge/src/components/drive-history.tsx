import apiFetch from '@wordpress/api-fetch';
import { useEffect, useState } from 'react';
import { age } from './activity';

interface Observation {
	local_node: number;
	observed_at: string;
}

export interface ObservationCache {
	records: Observation[];
	expires: number;
}

export function DriveHistory({
	session,
	shipId,
	name,
	now,
}: {
	shipId: number;
	session: { observations?: ObservationCache };
	name: (id: number) => string;
	now: number;
}) {
	const [records, setRecords] = useState<Observation[]>(
		session.observations?.records ?? []
	);
	useEffect(() => {
		let request: AbortController | undefined;
		let timer: ReturnType<typeof setTimeout>;
		function refresh() {
			clearTimeout(timer);
			request?.abort();
			if (document.hidden) {
				return;
			}
			timer = setTimeout(refresh, 60000);
			const controller = new AbortController();
			request = controller;
			apiFetch<Observation[]>({
				path: `/helm/v1/ships/${shipId}/observations`,
				signal: controller.signal,
			})
				.then((rows) => {
					if (!controller.signal.aborted) {
						session.observations = {
							records: rows,
							expires: Date.now() + 60000,
						};
						setRecords(rows);
					}
				})
				.catch(() => {
					/* Keep the last confirmed history until reconnection. */
				});
		}
		timer = setTimeout(
			refresh,
			Math.max(0, (session.observations?.expires ?? 0) - Date.now())
		);

		document.addEventListener('visibilitychange', refresh);
		window.addEventListener('online', refresh);
		return () => {
			clearTimeout(timer);
			request?.abort();
			document.removeEventListener('visibilitychange', refresh);
			window.removeEventListener('online', refresh);
		};
	}, [shipId, session]);
	if (!records.length) {
		return null;
	}
	const label = (r: Observation) =>
		'Possible drive activity near ' +
		name(r.local_node) +
		' · ' +
		age(r.observed_at, now);
	return (
		<details className="helm-drive-history">
			<summary>{label(records[0])}</summary>
			<strong>Private observations · Historical</strong>
			{records.map((r, i) => (
				<p key={i}>
					{label(r)}
					<br />
					{new Date(r.observed_at).toLocaleString()}
				</p>
			))}
		</details>
	);
}
