import { setGameClock } from '@helm/core';
import { describe, it, expect, vi } from 'vitest';
import { render, screen } from '@testing-library/react';
import type { DraftAction } from '@helm/actions';
import { DraftScanCard } from './draft-scan-card';
import preview from './scan-preview-fixture.json';

const TARGET_NAME = 'Tau Ceti';
const noop = vi.fn();
const draftProps = { onCancel: noop, onSubmit: noop, isSubmitting: false };

const draft: DraftAction<'scan_route'> = {
	type: 'scan_route',
	params: {
		target_node_id: 7,
		source_node_id: 1,
	},
};

describe('DraftScanCard', () => {
	it('shows the production forecast without scenario or time controls', () => {
		render(
			<DraftScanCard
				draft={draft}
				targetName={TARGET_NAME}
				preview={preview}
				{...draftProps}
			/>
		);
		expect(
			screen.getByRole('img', {
				name: /Estimated energy remaining, scan power draw, and cumulative discovery chance/,
			})
		).toBeVisible();
		expect(screen.getByText('12.0').closest('dl')).toHaveTextContent(
			'MJ/HR'
		);
		expect(screen.queryByRole('slider')).not.toBeInTheDocument();
		expect(screen.queryByRole('combobox')).not.toBeInTheDocument();
		expect(screen.getByRole('button', { name: 'Confirm' })).toBeEnabled();
	});

	it('blocks confirmation while loading or after an error, but permits retry', () => {
		const retry = vi.fn();
		const { rerender } = render(
			<DraftScanCard
				draft={draft}
				targetName={TARGET_NAME}
				previewLoading
				{...draftProps}
			/>
		);
		expect(screen.getByRole('button', { name: 'Confirm' })).toBeDisabled();
		expect(screen.getByRole('button', { name: 'Cancel' })).toBeEnabled();
		rerender(
			<DraftScanCard
				draft={draft}
				targetName={TARGET_NAME}
				previewError="Could not load forecast"
				onRetryPreview={retry}
				{...draftProps}
			/>
		);
		expect(screen.getByRole('alert')).toHaveTextContent(
			'Could not load forecast'
		);
		screen.getByRole('button', { name: 'Retry forecast' }).click();
		expect(retry).toHaveBeenCalledOnce();
		expect(screen.getByRole('button', { name: 'Confirm' })).toBeDisabled();
	});

	it('renders the target name in the title', () => {
		render(
			<DraftScanCard
				draft={draft}
				targetName={TARGET_NAME}
				distanceLy={11.9}
				{...draftProps}
			/>
		);
		expect(screen.getByText(/Tau Ceti/)).toBeInTheDocument();
	});

	it('renders the distance calculated from datacore coordinates', () => {
		render(
			<DraftScanCard
				draft={draft}
				targetName={TARGET_NAME}
				distanceLy={11.9}
				{...draftProps}
			/>
		);
		expect(screen.getByText('11.9')).toBeInTheDocument();
	});

	it('renders placeholder values for unknown fields', () => {
		const { container } = render(
			<DraftScanCard
				draft={draft}
				targetName={TARGET_NAME}
				distanceLy={11.9}
				{...draftProps}
			/>
		);
		const placeholders = container.querySelectorAll('*');
		const texts = Array.from(placeholders).map((el) => el.textContent);
		expect(texts.some((t) => t?.includes('--'))).toBe(true);
	});
});

it('shows both time scales on the route forecast without changing the plotted power', () => {
	const now = new Date().toISOString();
	setGameClock({ server_time: now, game_time: now, speed: 60 });
	try {
		render(
			<DraftScanCard
				draft={draft}
				targetName={TARGET_NAME}
				preview={preview}
				{...draftProps}
			/>
		);
		expect(screen.getByLabelText('Forecast time')).toHaveTextContent(
			/game · .* real/
		);
		expect(screen.getByText('12.0').closest('dl')).toHaveTextContent(
			'MJ/HR'
		);
	} finally {
		setGameClock({ server_time: now, game_time: now, speed: 1 });
	}
});
