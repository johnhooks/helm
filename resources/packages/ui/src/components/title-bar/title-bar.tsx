import type { CSSProperties, ReactNode } from 'react';
import type { LcarsTone } from '../../tones';

export interface TitleBarProps {
	/**
	 * A page title is the compact primary heading of a shell view.
	 */
	variant?: 'panel' | 'page';
	/**
	 * Panel title
	 */
	title: string;
	/**
	 * Optional subtitle or secondary info
	 */
	subtitle?: string;
	/**
	 * Right-side content (typically a StatusBadge)
	 */
	children?: ReactNode;
	/**
	 * Color tone for the title and border
	 */
	tone?: LcarsTone;
	/**
	 * Additional CSS class names
	 */
	className?: string;
	/**
	 * Inline styles
	 */
	style?: CSSProperties;
	/**
	 * Test ID for testing
	 */
	'data-testid'?: string;
}

export function TitleBar({
	variant = 'panel',
	title,
	subtitle,
	children,
	tone = 'gold',
	className = '',
	style,
	'data-testid': testId,
}: TitleBarProps) {
	const Heading = variant === 'page' ? 'h1' : 'h2';
	const classNames = [
		'helm-title-bar',
		variant === 'page' && 'helm-title-bar--page',
		`helm-tone--${tone}`,
		className,
	]
		.filter(Boolean)
		.join(' ');

	return (
		<header className={classNames} style={style} data-testid={testId}>
			<div className="helm-title-bar__content">
				<Heading className="helm-title-bar__title">
					{title}
					{subtitle && (
						<>
							<span className="helm-title-bar__separator">
								{' '}
								—{' '}
							</span>
							<span className="helm-title-bar__subtitle">
								{subtitle}
							</span>
						</>
					)}
				</Heading>
			</div>
			{children && (
				<div className="helm-title-bar__actions">{children}</div>
			)}
		</header>
	);
}
