import { createContext, useContext, useEffect, useRef, useState } from 'react';
import { __, sprintf } from '@wordpress/i18n';
import type { Ref } from 'react';
import {
	SegmentedControl,
	SystemGlyph,
	type EquipmentSlotProps,
} from '@helm/ui';
import { supports, mounts, type PioneerMount } from './variants';
import type { Viewer, PioneerDesign, Accessory } from './renderer';
import './pioneer-view.css';

export const PioneerDesignContext = createContext<
	{ design: PioneerDesign; accessory?: Accessory } | undefined
>(undefined);

export interface PioneerViewProps {
	selected?: PioneerMount;
	selectedRef?: Ref<HTMLButtonElement>;
	onSelect: (mount?: PioneerMount) => void;
	slots: Record<
		PioneerMount,
		Pick<EquipmentSlotProps, 'label' | 'model' | 'preview' | 'tone'> & {
			slug: string;
		}
	>;
}
export function PioneerView(props: PioneerViewProps) {
	const { slots, selected, selectedRef, onSelect } = props;
	const { design, accessory } = useContext(PioneerDesignContext) ?? {};
	const canvas = useRef<HTMLCanvasElement>(null);
	const viewer = useRef<Viewer>();
	const latest = useRef({ ...props, accessory });
	const [ready, setReady] = useState(false);
	const [failed, setFailed] = useState(false);
	const [view, setView] = useState(design ? 'lit' : 'drawing');
	useEffect(() => {
		if (ready) {
			viewer.current?.setDrawing(view === 'drawing');
		}
	}, [view, ready]);
	const supported =
		typeof window !== 'undefined' &&
		!!window.WebGL2RenderingContext &&
		!failed &&
		mounts.every((key) => supports(key, slots[key].slug));

	useEffect(() => {
		latest.current = { ...props, accessory };
		if (supported) {
			viewer.current?.update(slots, selected, accessory);
		}
	}, [props, slots, selected, supported, accessory]);

	useEffect(() => {
		const element = canvas.current;
		if (!supported || !element) {
			return;
		}
		setReady(false);
		let disposed = false;
		function fallback() {
			if (!disposed) {
				setFailed(true);
			}
		}
		element.addEventListener('webglcontextlost', fallback);
		import(/* webpackChunkName: "pioneer-viewer" */ './renderer')
			.then(({ createViewer }) => {
				if (disposed) {
					return;
				}
				const instance = createViewer(
					element,
					(key) => latest.current.onSelect(key),
					design
				);
				viewer.current = instance;
				instance.update(
					latest.current.slots,
					latest.current.selected,
					latest.current.accessory
				);
				setReady(true);
			})
			.catch(fallback);
		return () => {
			disposed = true;
			element.removeEventListener('webglcontextlost', fallback);
			viewer.current?.dispose();
			viewer.current = undefined;
		};
	}, [supported, design]);

	const name = design?.name ?? 'Meridian';
	return (
		<div className="helm-pioneer-view">
			{supported && (
				<div className="helm-pioneer-view__stage">
					<canvas
						ref={canvas}
						tabIndex={0}
						role="img"
						aria-label={sprintf(
							/* translators: %s is the ship design name. */
							__(
								'%s. Drag or use arrow keys to orbit. Use plus and minus to zoom, Home to reset.',
								'helm'
							),
							name
						)}
					/>
					{!ready && (
						<span role="status">{__('Loading ship…', 'helm')}</span>
					)}
					{ready && (
						<div className="helm-pioneer-view__tools">
							<button
								type="button"
								aria-label={__('Zoom in', 'helm')}
								onClick={() => viewer.current?.zoom(1.25)}
							>
								+
							</button>
							<button
								type="button"
								aria-label={__('Zoom out', 'helm')}
								onClick={() => viewer.current?.zoom(0.8)}
							>
								−
							</button>
							<button
								type="button"
								aria-label={__('Reset view', 'helm')}
								onClick={() => viewer.current?.reset()}
							>
								↺
							</button>
						</div>
					)}
				</div>
			)}
			<div className="helm-pioneer-view__parts">
				{mounts.map((key) => {
					const part = slots[key];
					return (
						<button
							type="button"
							key={key}
							className={'helm-tone--' + (part.tone ?? 'neutral')}
							ref={key === selected ? selectedRef : undefined}
							aria-pressed={selected === key}
							aria-label={part.label}
							title={part.label}
							data-preview={part.preview || undefined}
							onClick={() => onSelect(key)}
						>
							<SystemGlyph mount={key} />
							<b>{part.model}</b>
						</button>
					);
				})}
			</div>
			{supported && !design && (
				<SegmentedControl
					className="helm-pioneer-view__switch"
					aria-label={__('Ship view', 'helm')}
					size="sm"
					tone="gold"
					value={view}
					options={[
						{ value: 'drawing', label: __('Drawing', 'helm') },
						{ value: 'lit', label: __('Lit', 'helm') },
					]}
					onChange={setView}
				/>
			)}
		</div>
	);
}
