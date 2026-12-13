import { __ } from '@wordpress/i18n';
import { useEffect } from '@wordpress/element';
import ServerSideRender from '../../custom-components/ServerRender';
import useInlineText from '../../custom-components/useInlineText';
import { useBlockProps, InspectorControls } from '@wordpress/block-editor';
import {
	PanelBody,
	TextControl,
	TextareaControl,
	SelectControl,
	RangeControl,
	ToggleControl,
	TabPanel,
	__experimentalToggleGroupControl as ToggleGroupControl,
	__experimentalToggleGroupControlOption as ToggleGroupControlOption,
} from '@wordpress/components';

import ColorPopover from '../../custom-components/ColorPopover';
import BackgroundControl from '../../custom-components/BackgroundControl';
import BorderControl from '../../custom-components/BorderControl';
import BoxShadowControls from '../../custom-components/BoxShadowControls';
import IconPicker from '../../custom-components/IconPicker';
import SpacingControl from '../../custom-components/SpacingControl';
import TypographyControls from '../../custom-components/TypographyControls';
import ResponsiveWrapper from '../../custom-components/ResponsiveWrapper';
import AdvancedControls from '../../custom-components/AdvancedControls';

import './editor.scss';

// Desktop keeps the base key; tablet / mobile append a suffix (e.g. gapTablet).
const getKey = (base, device) =>
	device === 'desktop' ? base : `${base}${device.charAt(0).toUpperCase() + device.slice(1)}`;

const TYPES = [
	['info', __('Info', 'shapeblock'), '#2563eb'],
	['success', __('Success', 'shapeblock'), '#15803d'],
	['warning', __('Warning', 'shapeblock'), '#b45309'],
	['error', __('Error', 'shapeblock'), '#dc2626'],
	['neutral', __('Neutral', 'shapeblock'), '#475569'],
];

export default function Edit({ attributes, setAttributes, clientId }) {
	const { blockId, type, btnText, btnStyle, remember } = attributes;
	const icon = attributes.showIcon !== false;
	const close = attributes.dismissible !== false;

	useEffect(() => {
		if (!blockId) {
			setAttributes({ blockId: 'shapeblock-alert-' + clientId.slice(0, 6) });
		}
	}, [blockId, clientId, setAttributes]);

	const set = (key) => (v) => setAttributes({ [key]: v });
	const text = (label, key, help) => <TextControl label={label} help={help} value={attributes[key] || ''} onChange={set(key)} __next40pxDefaultSize __nextHasNoMarginBottom />;
	const toggle = (label, key) => <ToggleControl label={label} checked={!!attributes[key]} onChange={set(key)} __nextHasNoMarginBottom />;
	const color = (label, key) => <ColorPopover label={label} color={attributes[key]} onChange={(v) => setAttributes({ [key]: v })} />;
	const bg = (label, c, g) => (
		<BackgroundControl label={label} colorValue={attributes[c]} gradientValue={attributes[g]} onColorChange={(v) => setAttributes({ [c]: v && typeof v === 'object' ? v.hex : v || '' })} onGradientChange={(v) => setAttributes({ [g]: v || '' })} />
	);
	const group = (label, key, options, fallback, hideLabel = false) => (
		<div className="shapeblock-caps-label">
			<ToggleGroupControl label={label} hideLabelFromVision={hideLabel} value={attributes[key] || fallback} onChange={set(key)} isBlock __next40pxDefaultSize __nextHasNoMarginBottom>
				{options.map(([value, title]) => <ToggleGroupControlOption key={value} value={value} label={title} />)}
			</ToggleGroupControl>
		</div>
	);
	const slider = (key, max, min = 0) => (
		<RangeControl
			value={attributes[key] !== '' && attributes[key] != null ? Number(attributes[key]) : undefined}
			onChange={(v) => setAttributes({ [key]: v == null ? '' : String(v) })}
			min={min}
			max={max}
			allowReset
			__next40pxDefaultSize
			__nextHasNoMarginBottom
		/>
	);
	// Responsive slider, stored as a string per device so render.php can tell "not set" from 0.
	const num = (label, key, max = 100, min = 0) => <ResponsiveWrapper label={label}>{(device) => slider(getKey(key, device), max, min)}</ResponsiveWrapper>;
	const single = (label, key, max = 100) => (
		<div>
			<p className="components-base-control__label">{label}</p>
			{slider(key, max)}
		</div>
	);
	const typo = (key) => (
		<ResponsiveWrapper label={__('Typography', 'shapeblock')}>
			{(device) => <TypographyControls attributes={attributes} setAttributes={setAttributes} attributeKey={getKey(key, device)} />}
		</ResponsiveWrapper>
	);
	const padding = (label, key) => (
		<ResponsiveWrapper label={label}>
			{(device) => <SpacingControl values={attributes[getKey(key, device)]} onChange={(v) => setAttributes({ [getKey(key, device)]: v })} />}
		</ResponsiveWrapper>
	);

	// --- Tab 1: Content -----------------------------------------------------------
	const contentTab = (
		<>
			<PanelBody title={__('Alert', 'shapeblock')} initialOpen={true}>
				<div className="shapeblock-alert-picker" role="radiogroup" aria-label={__('Type', 'shapeblock')}>
					{TYPES.map(([value, label, dot]) => (
						<button type="button" key={value} role="radio" aria-checked={(type || 'info') === value} className={(type || 'info') === value ? 'is-active' : ''} onClick={() => setAttributes({ type: value })}>
							<span className="shapeblock-alert-picker__dot" style={{ background: dot }} />
							{label}
						</button>
					))}
				</div>
				<SelectControl
					label={__('Design', 'shapeblock')}
					value={attributes.design || 'soft'}
					options={[
						{ value: 'soft', label: __('Soft', 'shapeblock') },
						{ value: 'left', label: __('Line on the Left', 'shapeblock') },
						{ value: 'outline', label: __('Outline', 'shapeblock') },
						{ value: 'top', label: __('Card with a Line on Top', 'shapeblock') },
						{ value: 'solid', label: __('Solid', 'shapeblock') },
					]}
					onChange={set('design')}
					__next40pxDefaultSize
					__nextHasNoMarginBottom
				/>
			</PanelBody>
			<PanelBody title={__('Text', 'shapeblock')} initialOpen={true}>
				<p className="shapeblock-alert-note">{__('Click any text on the preview to edit it there.', 'shapeblock')}</p>
				{text(__('Title', 'shapeblock'), 'title', __('Leave empty for a one-line alert.', 'shapeblock'))}
				<SelectControl label={__('Title HTML Tag', 'shapeblock')} value={attributes.titleTag || 'h4'} options={['h2', 'h3', 'h4', 'h5', 'h6', 'p', 'div'].map((t) => ({ value: t, label: t.toUpperCase() }))} onChange={set('titleTag')} __next40pxDefaultSize __nextHasNoMarginBottom />
				<TextareaControl label={__('Message', 'shapeblock')} value={attributes.text || ''} onChange={set('text')} __nextHasNoMarginBottom />
			</PanelBody>
			<PanelBody title={__('Icon', 'shapeblock')} initialOpen={false}>
				<ToggleControl label={__('Show', 'shapeblock')} checked={icon} onChange={set('showIcon')} __nextHasNoMarginBottom />
				{icon && (
					<>
						<IconPicker label={__('Icon', 'shapeblock')} value={attributes.icon} onChange={set('icon')} />
						<p className="shapeblock-alert-note">{__('Left empty, the icon follows the type of alert.', 'shapeblock')}</p>
						{group(__('Position', 'shapeblock'), 'iconPosition', [['left', __('Left', 'shapeblock')], ['top', __('Top', 'shapeblock')]], 'left')}
						{group(__('View', 'shapeblock'), 'iconView', [['plain', __('Plain', 'shapeblock')], ['circle', __('In a Circle', 'shapeblock')]], 'plain')}
					</>
				)}
			</PanelBody>
			<PanelBody title={__('Button', 'shapeblock')} initialOpen={false}>
				{text(__('Text', 'shapeblock'), 'btnText', __('Leave empty to hide the button.', 'shapeblock'))}
				{btnText && (
					<>
						{text(__('Link', 'shapeblock'), 'btnUrl')}
						{toggle(__('Open in a New Tab', 'shapeblock'), 'btnNewTab')}
						{toggle(__('Add rel="nofollow"', 'shapeblock'), 'btnNofollow')}
						{group(__('Style', 'shapeblock'), 'btnStyle', [['link', __('Link', 'shapeblock')], ['fill', __('Filled', 'shapeblock')]], 'link')}
						{group(__('Position', 'shapeblock'), 'btnPosition', [['below', __('Under the Text', 'shapeblock')], ['side', __('At the End', 'shapeblock')]], 'below')}
					</>
				)}
			</PanelBody>
			<PanelBody title={__('Close Button', 'shapeblock')} initialOpen={false}>
				<ToggleControl label={__('Show', 'shapeblock')} checked={close} onChange={set('dismissible')} __nextHasNoMarginBottom />
				{close && (
					<SelectControl
						label={__('After a Visitor Closes It', 'shapeblock')}
						value={remember || 'none'}
						options={[
							{ value: 'none', label: __('Show again on the next page load', 'shapeblock') },
							{ value: 'session', label: __('Stay closed for this visit', 'shapeblock') },
							{ value: 'days', label: __('Stay closed for some days', 'shapeblock') },
						]}
						help={remember && remember !== 'none' ? __('Kept in the visitor’s own browser. A changed message shows again.', 'shapeblock') : undefined}
						onChange={set('remember')}
						__next40pxDefaultSize
						__nextHasNoMarginBottom
					/>
				)}
				{close && remember === 'days' && <RangeControl label={__('Days', 'shapeblock')} value={Number(attributes.rememberDays) || 7} onChange={(v) => setAttributes({ rememberDays: String(v || 7) })} min={1} max={365} __next40pxDefaultSize __nextHasNoMarginBottom />}
			</PanelBody>
		</>
	);

	// --- Tab 2: Layout ------------------------------------------------------------
	const layoutTab = (
		<PanelBody title={__('Layout', 'shapeblock')} initialOpen={true}>
			<ResponsiveWrapper label={__('Alignment', 'shapeblock')}>
				{(device) => group(__('Alignment', 'shapeblock'), getKey('align', device), [['left', __('Left', 'shapeblock')], ['center', __('Center', 'shapeblock')], ['right', __('Right', 'shapeblock')]], device === 'desktop' ? 'left' : '', true)}
			</ResponsiveWrapper>
			{num(__('Maximum Width (px)', 'shapeblock'), 'maxWidth', 1400, 200)}
			{icon && num(__('Space After the Icon (px)', 'shapeblock'), 'gap', 60)}
			{icon && num(__('Icon Size (px)', 'shapeblock'), 'iconSize', 100, 10)}
			{num(__('Space Under the Title (px)', 'shapeblock'), 'titleSpacing', 40)}
			{padding(__('Padding', 'shapeblock'), 'padding')}
		</PanelBody>
	);

	// --- Tab 3: Style -------------------------------------------------------------
	const styleTab = (
		<>
			<PanelBody title={__('Box', 'shapeblock')} initialOpen={true}>
				{color(__('Main Color', 'shapeblock'), 'accentColor')}
				<p className="shapeblock-alert-note">{__('Paints the icon, the lines and the tint of every design.', 'shapeblock')}</p>
				{bg(__('Background', 'shapeblock'), 'background', 'backgroundGradient')}
				<BorderControl label={__('Border', 'shapeblock')} value={attributes.border} onChange={set('border')} />
				{num(__('Border Radius (px)', 'shapeblock'), 'radius', 80)}
				<BoxShadowControls label={__('Shadow', 'shapeblock')} value={attributes.boxShadow} onChange={set('boxShadow')} />
			</PanelBody>
			{icon && (
				<PanelBody title={__('Icon', 'shapeblock')} initialOpen={false}>
					{color(__('Color', 'shapeblock'), 'iconColor')}
					{attributes.iconView === 'circle' && color(__('Circle Color', 'shapeblock'), 'iconBg')}
				</PanelBody>
			)}
			<PanelBody title={__('Title', 'shapeblock')} initialOpen={false}>
				{color(__('Color', 'shapeblock'), 'titleColor')}
				{typo('titleTypography')}
			</PanelBody>
			<PanelBody title={__('Message', 'shapeblock')} initialOpen={false}>
				{color(__('Color', 'shapeblock'), 'textColor')}
				{color(__('Link Color', 'shapeblock'), 'linkColor')}
				{typo('textTypography')}
			</PanelBody>
			{btnText && (
				<PanelBody title={__('Button', 'shapeblock')} initialOpen={false}>
					{color(__('Text Color', 'shapeblock'), 'btnColor')}
					{color(__('Text Color on Hover', 'shapeblock'), 'btnHoverColor')}
					{btnStyle === 'fill' && (
						<>
							{color(__('Background', 'shapeblock'), 'btnBg')}
							{color(__('Background on Hover', 'shapeblock'), 'btnHoverBg')}
							{single(__('Border Radius (px)', 'shapeblock'), 'btnRadius', 60)}
						</>
					)}
					{typo('btnTypography')}
				</PanelBody>
			)}
			{close && (
				<PanelBody title={__('Close Button', 'shapeblock')} initialOpen={false}>
					{color(__('Color', 'shapeblock'), 'closeColor')}
				</PanelBody>
			)}
		</>
	);

	// The texts are typed right on the preview.
	const inlineRef = useInlineText([
		{ selector: '.shapeblock-alert__title', save: (i, v) => setAttributes({ title: v }) },
		{ selector: '.shapeblock-alert__desc', multiline: true, save: (i, v) => setAttributes({ text: v }) },
		{ selector: '.shapeblock-alert__btn', save: (i, v) => setAttributes({ btnText: v }) },
	]);

	return (
		<div {...useBlockProps()}>
			<InspectorControls>
				<TabPanel
					className="shapeblock-inspector-tabs"
					activeClass="is-active"
					tabs={[
						{ name: 'content', title: __('Content', 'shapeblock') },
						{ name: 'layout', title: __('Layout', 'shapeblock') },
						{ name: 'style', title: __('Style', 'shapeblock') },
						{ name: 'advanced', title: __('Advanced', 'shapeblock') },
					]}
				>
					{(tab) =>
						tab.name === 'content' ? contentTab :
						tab.name === 'layout' ? layoutTab :
						tab.name === 'style' ? styleTab :
						<AdvancedControls attributes={attributes} setAttributes={setAttributes} />
					}
				</TabPanel>
			</InspectorControls>
			<div ref={inlineRef}>
				<ServerSideRender block="shapeblock/alert-box" attributes={attributes} httpMethod="POST" />
			</div>
		</div>
	);
}
