import type { ReactNode } from 'react';

export interface LcarsPanelProps {
	title: string;
	/**
	 * Buttons attached to the upper bend, in tab order.
	 */
	controls?: ReactNode;
	/**
	 * Optional action above the lower bend.
	 */
	footer?: ReactNode;
	/**
	 * Omit to overlay a full-bleed display in the same positioned parent.
	 */
	children?: ReactNode;
}

/**
 * A curved instrument frame that fills its positioned parent.
 */
export function LcarsPanel({
	title,
	controls,
	footer,
	children,
}: LcarsPanelProps) {
	return (
		<div className="helm-lcars-panel">
			<div className="helm-lcars-panel__rail">
				<div className="helm-lcars-panel__top">
					<i />
					<i />
					<b>{title}</b>
					<i />
				</div>
				<div className="helm-lcars-panel__base" aria-hidden="true">
					<i />
					<i />
					<i />
				</div>
			</div>
			{controls && (
				<div className="helm-lcars-panel__controls">{controls}</div>
			)}
			{children && (
				<div className="helm-lcars-panel__content">{children}</div>
			)}
			{footer && <div className="helm-lcars-panel__footer">{footer}</div>}
		</div>
	);
}
