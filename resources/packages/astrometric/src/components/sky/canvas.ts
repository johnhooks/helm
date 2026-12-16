import { clamp } from './perspective';

export function wheelFactor(event: WheelEvent) {
	return Math.exp(
		clamp(event.deltaY * (event.deltaMode ? 0.033 : 0.0015), -0.5, 0.5)
	);
}

export function observeCanvas(
	ctx: CanvasRenderingContext2D,
	canvas: HTMLCanvasElement,
	request: () => void
) {
	const resize = new ResizeObserver(() => {
		const ratio = Math.min(window.devicePixelRatio, 2);
		canvas.width = Math.round(canvas.clientWidth * ratio);
		canvas.height = Math.round(canvas.clientHeight * ratio);
		ctx.setTransform(ratio, 0, 0, ratio, 0, 0);
		request();
	});
	resize.observe(canvas);
	return resize;
}
