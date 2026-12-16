import { useEffect, useMemo, useState, type ReactNode } from 'react';
import { Button, SegmentedControl } from '@helm/ui';
import { PioneerDesignContext } from '../pioneer-view';
import type { PioneerDesign } from '../renderer';
import { explorer } from '../explorer';
import { engines, type Sublight } from '../propulsion';
import { installField } from './field';
import './warp-preview.css';

const stops = [
	{ label: 'Idle', value: '0' },
	{ label: 'Charge', value: '0.36' },
	{ label: 'Open gate', value: '0.64' },
	{ label: 'Transit', value: '0.81' },
];

export function WarpPreview({ children }: { children: ReactNode }) {
	const [motor, setMotor] = useState<Sublight>('Twin');
	const accessory = useMemo(
		() => ({ id: motor, build: () => engines(motor) }),
		[motor]
	);
	const [step, setStep] = useState('0');
	const [playing, setPlaying] = useState(false);
	const controller = useMemo(
		() => ({
			progress: 0,
			show(value: number) {
				this.progress = value;
			},
		}),
		[]
	);
	const design = useMemo<PioneerDesign>(
		() => ({
			...explorer,
			yaw: -0.491,
			pitch: 0.157,
			setup: (scene, renderer, redraw) =>
				installField(scene, renderer, redraw, controller),
		}),
		[controller]
	);
	useEffect(() => {
		if (!playing) {
			controller.show(Number(step));
			return;
		}
		const offset = stops.some((stop) => stop.value === step)
			? 0
			: Number(step);
		const start = performance.now() - 5600 * offset;
		let id = 0;
		function tick(now: number) {
			const elapsed = Math.max(0, (now - start) / 5600);
			if (elapsed >= 1) {
				setPlaying(false);
				setStep('0');
				return;
			}
			controller.show(elapsed);
			id = requestAnimationFrame(tick);
		}
		id = requestAnimationFrame(tick);
		return () => cancelAnimationFrame(id);
	}, [playing, controller, step]);
	const paused = !stops.some((stop) => stop.value === step);
	const playLabel = paused ? 'Resume' : 'Run jump';
	return (
		<PioneerDesignContext.Provider value={{ design, accessory }}>
			<div className="warp-preview">
				<div className="warp-preview__controls">
					<div className="retro-sublight">
						<h2>Sublight</h2>
						<SegmentedControl
							size="sm"
							tone="gold"
							aria-label="Sublight engines"
							options={[
								{ label: 'Twin', value: 'Twin' },
								{ label: 'Quad', value: 'Quad' },
							]}
							value={motor}
							onChange={(v) => setMotor(v as Sublight)}
						/>
					</div>
					<h2>Warp ring</h2>
					<SegmentedControl
						size="sm"
						tone="teal"
						aria-label="Jump stage"
						options={stops}
						value={playing ? 'play' : step}
						onChange={(value) => {
							setPlaying(false);
							setStep(value);
						}}
					/>
					<Button
						variant="primary"
						tone="teal"
						onClick={() => {
							if (playing) {
								setStep(String(controller.progress));
							}
							setPlaying(!playing);
						}}
					>
						{playing ? 'Pause' : playLabel}
					</Button>
				</div>
				{children}
			</div>
		</PioneerDesignContext.Provider>
	);
}
