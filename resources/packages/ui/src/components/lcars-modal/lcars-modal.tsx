import type { ReactNode } from 'react';
import { Modal } from '@wordpress/components';
import { Button } from '../button';
import { TitleBar } from '../title-bar';
import type { LcarsTone } from '../../tones';

export interface LcarsModalProps {
	/**
	 * Modal title
	 */
	title: string;
	/**
	 * Called when modal should close
	 */
	onRequestClose: () => void;
	/**
	 * Main content
	 */
	children: ReactNode;
	/**
	 * Footer content (typically buttons)
	 */
	footer?: ReactNode;
	/**
	 * Color tone
	 */
	tone?: LcarsTone;
	variant?: 'default' | 'compact';
	/**
	 * Size variant
	 */
	size?: 'small' | 'medium' | 'large' | 'screen';
	/**
	 * Return action for a full screen overlay.
	 */
	closeLabel?: string;
	/**
	 * Whether modal is open
	 */
	isOpen?: boolean;
	/**
	 * Test ID for testing
	 */
	'data-testid'?: string;
}

export function LcarsModal({
	title,
	onRequestClose,
	children,
	footer,
	tone = 'gold',
	variant = 'default',
	size = 'medium',
	closeLabel = 'Close',
	isOpen = true,
	'data-testid': testId,
}: LcarsModalProps) {
	if (!isOpen) {
		return null;
	}

	const compact = variant === 'compact' && size !== 'screen';
	return (
		<Modal
			contentLabel={title}
			shouldCloseOnClickOutside
			shouldCloseOnEsc
			onRequestClose={onRequestClose}
			className={`helm-page-root helm-lcars-modal helm-tone--${tone} helm-lcars-modal--${size}${
				compact ? ' helm-lcars-modal--compact' : ''
			}`}
			overlayClassName={
				compact
					? 'helm-lcars-modal__overlay helm-lcars-modal__overlay--compact'
					: 'helm-lcars-modal__overlay'
			}
			__experimentalHideHeader
		>
			<div className="helm-lcars-modal__inner" data-testid={testId}>
				{size === 'screen' ? (
					<header className="helm-lcars-modal__heading">
						<h1>{title}</h1>
						<Button variant="ghost" onClick={onRequestClose}>
							{closeLabel}
						</Button>
					</header>
				) : (
					<TitleBar title={title} tone={tone}>
						<button
							type="button"
							className="helm-lcars-modal__close"
							onClick={onRequestClose}
							aria-label="Close modal"
						>
							×
						</button>
					</TitleBar>
				)}

				<div className="helm-lcars-modal__content">{children}</div>

				{footer && (
					<div className="helm-lcars-modal__footer">{footer}</div>
				)}
			</div>
		</Modal>
	);
}
