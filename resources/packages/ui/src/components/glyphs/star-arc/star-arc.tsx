import type { CSSProperties } from 'react';
import type { SpectralClass } from '../star-glyph';
import { spectralColor } from '../spectral-color';
import './star-arc.css';

export interface StarArcProps {
	spectralClass?: SpectralClass;
	/**
	 * Diameter of the full star behind the cropped window, in pixels.
	 */
	diameter?: number;
	/**
	 * Width and height of the visible crop.
	 */
	width?: CSSProperties['width'];
	height?: CSSProperties['height'];
	className?: string;
	style?: CSSProperties;
}

export function StarArc({
	spectralClass = 'G',
	diameter = 240,
	width = 40,
	height = '100%',
	className = '',
	style,
}: StarArcProps) {
	return (
		<span
			className={`helm-star-arc ${className}`.trim()}
			style={
				{
					width,
					height,
					'--helm-star-arc-color': spectralColor[spectralClass],
					...style,
				} as CSSProperties
			}
			aria-hidden="true"
		>
			<span className="helm-star-arc__clip">
				<span
					className="helm-star-arc__disc"
					style={{ width: diameter, height: diameter }}
				/>
			</span>
		</span>
	);
}
