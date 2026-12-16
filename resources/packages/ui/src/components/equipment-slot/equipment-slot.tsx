import { forwardRef } from 'react';
import type { CSSProperties, ReactNode } from 'react';
import type { LcarsTone } from '../../tones';

export interface EquipmentSlotProps {
	/**
	 * Full accessible name including the system, installed item and any preview.
	 */
	label: string;
	/**
	 * Short model name displayed when the slot is large enough.
	 */
	model: string;
	icon: ReactNode;
	tone?: LcarsTone;
	selected?: boolean;
	preview?: boolean;
	onSelect: () => void;
	className?: string;
	style?: CSSProperties;
}

export const EquipmentSlot = forwardRef<HTMLButtonElement, EquipmentSlotProps>(
	function EquipmentSlot(
		{
			label,
			model,
			icon,
			tone = 'neutral',
			selected = false,
			preview = false,
			onSelect,
			className = '',
			style,
		},
		ref
	) {
		return (
			<button
				ref={ref}
				type="button"
				className={`helm-equipment-slot helm-tone--${tone} ${className}`}
				style={style}
				aria-label={label}
				title={label}
				aria-pressed={selected}
				data-preview={preview || undefined}
				onClick={onSelect}
			>
				<svg
					className="helm-equipment-slot__frame"
					viewBox="-50 -50 100 100"
					fill="none"
					stroke="currentColor"
					aria-hidden="true"
				>
					<rect
						x="-57"
						y="-57"
						width="114"
						height="114"
						rx="6"
						strokeWidth="1.3"
						opacity=".5"
					/>
					<path
						strokeWidth={selected ? 6 : 2}
						d="M-58-38V-58H-38M-58 38V58H-38M58-38V-58H38M58 38V58H38"
					/>
				</svg>
				<span
					className="helm-equipment-slot__content"
					key={model + preview}
					aria-hidden="true"
				>
					{icon}
					<b>{model}</b>
				</span>
			</button>
		);
	}
);
