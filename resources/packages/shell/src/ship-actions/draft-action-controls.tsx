import { __ } from '@wordpress/i18n';
import type { HelmError } from '@helm/errors';
import { Button } from '@helm/ui';

export function draftActionError(error?: HelmError | null) {
	return error
		? {
				code: error.message,
				detail: error.isSafe ? error.detail : undefined,
		  }
		: undefined;
}

export function DraftActionControls({
	onCancel,
	onSubmit,
	isSubmitting,
	disabled = false,
	disabledReason,
}: {
	onCancel: () => void;
	onSubmit: () => void;
	isSubmitting: boolean;
	disabled?: boolean;
	disabledReason?: string;
}) {
	return (
		<div>
			{disabledReason && <p role="status">{disabledReason}</p>}
			<div className="helm-flex helm-items-center helm-justify-end helm-gap-x-2">
				<Button
					size="sm"
					variant="tertiary"
					onClick={onCancel}
					disabled={isSubmitting}
				>
					{__('Cancel', 'helm')}
				</Button>
				<Button
					size="sm"
					variant="primary"
					onClick={onSubmit}
					disabled={isSubmitting || disabled}
				>
					{isSubmitting
						? __('Submitting…', 'helm')
						: __('Confirm', 'helm')}
				</Button>
			</div>
		</div>
	);
}
