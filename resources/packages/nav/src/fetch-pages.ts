import apiFetch from '@wordpress/api-fetch';

/**
 * Read one complete collection before replacing any local discoveries.
 */
export async function fetchPages<T extends { id: number }>(
	path: (page: number, perPage: number) => string
): Promise<T[]> {
	const rows: T[] = [];
	let pages = 1;
	let total: string | null = null;
	for (let page = 1; page <= pages; page++) {
		const response = await apiFetch({
			path: path(page, 500),
			parse: false as const,
		});
		const count = response.headers.get('X-WP-Total');
		const pageCount = Number(response.headers.get('X-WP-TotalPages')) || 1;
		if (page === 1) {
			total = count;
			pages = pageCount;
		} else if (pageCount !== pages || count !== total) {
			throw new Error('Navigation totals changed during pagination.');
		}
		rows.push(...(await response.json()));
	}
	if (
		(total !== null && Number(total) !== rows.length) ||
		new Set(rows.map(({ id }) => id)).size !== rows.length
	) {
		throw new Error('Incomplete navigation collection.');
	}
	return rows;
}
