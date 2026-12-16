import { __ } from '@wordpress/i18n';
import { Icon, cog } from '@wordpress/icons';
import { Dropdown, Panel, SegmentedControl, Toggle } from '@helm/ui';

export interface ViewportConfigProps {
	display: string;
	onDisplayChange: (display: string) => void;
	starSize: string;
	onStarSizeChange: (size: string) => void;
	jumpRangeOnly: boolean;
	onJumpRangeOnlyChange: (enabled: boolean) => void;
	showRoutes: boolean;
	onShowRoutesChange: (enabled: boolean) => void;
	showLabels: boolean;
	onShowLabelsChange: (enabled: boolean) => void;
}

const STAR_SIZE_OPTIONS = [
	{ value: 'sm', label: __('S', 'helm') },
	{ value: 'md', label: __('M', 'helm') },
	{ value: 'lg', label: __('L', 'helm') },
];

export function ViewportConfig({
	display,
	onDisplayChange,
	starSize,
	onStarSizeChange,
	jumpRangeOnly,
	onJumpRangeOnlyChange,
	showRoutes,
	onShowRoutesChange,
	showLabels,
	onShowLabelsChange,
}: ViewportConfigProps) {
	return (
		<div className="helm-bridge__config">
			<Dropdown
				label={__('Viewport settings', 'helm')}
				placement="bottom-end"
				renderTrigger={(props) => (
					<button
						{...props}
						type="button"
						className="helm-bridge__config-trigger"
						aria-label={__('Viewport settings', 'helm')}
					>
						<Icon icon={cog} size={20} />
					</button>
				)}
			>
				<Panel tone="neutral" padding="sm">
					<div className="helm-bridge__config-field">
						<span className="helm-bridge__config-label">
							{__('View', 'helm')}
						</span>
						<SegmentedControl
							options={[
								{
									value: 'classic',
									label: __('Classic', 'helm'),
								},
								{ value: 'sky', label: __('Sky', 'helm') },
								{ value: 'lcars', label: __('LCARS', 'helm') },
							]}
							aria-label={__('View', 'helm')}
							value={display}
							onChange={onDisplayChange}
							size="sm"
						/>
					</div>
					<div
						className="helm-bridge__config-field"
						style={{ minWidth: 200 }}
					>
						<span className="helm-bridge__config-label">
							{__('Star size', 'helm')}
						</span>
						<SegmentedControl
							options={STAR_SIZE_OPTIONS}
							value={starSize}
							onChange={onStarSizeChange}
							size="sm"
						/>
					</div>
					<div className="helm-bridge__config-field">
						<Toggle
							label={__('Jump range', 'helm')}
							checked={jumpRangeOnly}
							onChange={onJumpRangeOnlyChange}
							size="sm"
						/>
					</div>
					<div className="helm-bridge__config-field">
						<Toggle
							label={__('Show routes', 'helm')}
							checked={showRoutes}
							onChange={onShowRoutesChange}
							size="sm"
						/>
					</div>
					<div className="helm-bridge__config-field">
						<Toggle
							label={__('Labels', 'helm')}
							checked={showLabels}
							onChange={onShowLabelsChange}
							size="sm"
						/>
					</div>
				</Panel>
			</Dropdown>
		</div>
	);
}
