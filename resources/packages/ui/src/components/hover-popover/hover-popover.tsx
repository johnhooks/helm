import { Popover as WPPopover } from '@wordpress/components';
import type {
	ComponentType,
	HTMLAttributes,
	ReactNode,
	SyntheticEvent,
} from 'react';
import type { LcarsTone } from '../../tones';
import './hover-popover.css';

// Limit the animated WordPress component's polymorphic JSX type to the public
// props this wrapper uses. Its full inferred union exceeds TypeScript's limit.
type PositionedPopoverProps = HTMLAttributes<HTMLDivElement> & {
	anchor: HTMLElement;
	placement: 'top';
	offset: number;
	focusOnMount: false;
	constrainTabbing: false;
	animate: false;
	onClose: () => void;
	onFocusOutside: (event: SyntheticEvent) => void;
};
const PositionedPopover = WPPopover as ComponentType<PositionedPopoverProps>;

export interface HoverPopoverProps {
	/**
	 * Matches the active anchor's aria-describedby attribute.
	 */
	id: string;
	anchor: HTMLElement;
	children: ReactNode;
	tone?: LcarsTone;
	onClose: () => void;
	onEnter: () => void;
	onLeave: () => void;
	className?: string;
}

/**
 * Passive, structured hover information. The caller owns visibility and the
 * anchor's description relationship; focus stays on the anchor.
 */
export function HoverPopover({
	id,
	anchor,
	children,
	tone = 'neutral',
	onClose,
	onEnter,
	onLeave,
	className = '',
}: HoverPopoverProps) {
	return (
		<PositionedPopover
			anchor={anchor}
			placement="top"
			offset={8}
			focusOnMount={false}
			constrainTabbing={false}
			animate={false}
			onClose={onClose}
			onMouseEnter={onEnter}
			onMouseLeave={onLeave}
			onFocus={onEnter}
			onFocusOutside={(event) => {
				if (!anchor.contains(event.target as Node)) {
					onClose();
				}
			}}
			className={`helm-page-root helm-tone--${tone} helm-hover-popover ${className}`.trim()}
		>
			<div id={id} role="tooltip">
				{children}
			</div>
		</PositionedPopover>
	);
}
