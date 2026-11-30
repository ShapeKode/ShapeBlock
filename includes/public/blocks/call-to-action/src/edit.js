import { __ } from '@wordpress/i18n';
import { useEffect } from '@wordpress/element';
import ServerSideRender from '../../custom-components/ServerRender';
import useInlineText from '../../custom-components/useInlineText';
import { useBlockProps, InspectorControls, MediaUpload, MediaUploadCheck } from '@wordpress/block-editor';
import {
	PanelBody,
	TextControl,
	TextareaControl,
	SelectControl,
	RangeControl,
	ToggleControl,
	Button,
	TabPanel,
	__experimentalToggleGroupControl as ToggleGroupControl,
	__experimentalToggleGroupControlOption as ToggleGroupControlOption,
} from '@wordpress/components';

import ColorPopover from '../../custom-components/ColorPopover';
import BackgroundControl from '../../custom-components/BackgroundControl';
import BackgroundImageControls from '../../custom-components/BackgroundImageControls';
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

// A small drawing of each layout, for the layout picker.
const pic = (children) => (
	<svg className="shapeblock-cta-layouts__sample" viewBox="0 0 60 36" aria-hidden="true">
		<rect x="1" y="1" width="58" height="34" rx="4" fill="none" stroke="currentColor" strokeWidth="1.5" />
		{children}
	</svg>
);
const line = (x, y, w, h = 3, o = 1) => <rect x={x} y={y} width={w} height={h} rx="1.5" fill="currentColor" opacity={o} />;
const LAYOUTS = [
	{ value: 'stacked', label: __('Stacked', 'shapeblock'), svg: pic(<>{line(8, 8, 30, 4)}{line(8, 16, 40, 2, 0.5)}{line(8, 24, 14, 5)}</>) },
	{ value: 'inline', label: __('Side by Side', 'shapeblock'), svg: pic(<>{line(7, 12, 26, 4)}{line(7, 20, 30, 2, 0.5)}{line(40, 15, 14, 6)}</>) },
	{ value: 'media-left', label: __('Image Left', 'shapeblock'), svg: pic(<><rect x="5" y="6" width="20" height="24" rx="2" fill="currentColor" opacity="0.35" />{line(30, 10, 22, 4)}{line(30, 18, 24, 2, 0.5)}{line(30, 24, 12, 4)}</>) },
	{ value: 'media-right', label: __('Image Right', 'shapeblock'), svg: pic(<><rect x="35" y="6" width="20" height="24" rx="2" fill="currentColor" opacity="0.35" />{line(6, 10, 22, 4)}{line(6, 18, 24, 2, 0.5)}{line(6, 24, 12, 4)}</>) },
	{ value: 'cover', label: __('Background Image', 'shapeblock'), svg: pic(<><rect x="1" y="1" width="58" height="34" rx="4" fill="currentColor" opacity="0.3" />{line(15, 11, 30, 4)}{line(12, 19, 36, 2, 0.6)}{line(23, 25, 14, 5)}</>) },
	{ value: 'card', label: __('Card', 'shapeblock'), svg: pic(<><rect x="12" y="5" width="36" height="26" rx="3" fill="none" stroke="currentColor" strokeWidth="1.2" />{line(19, 11, 22, 3)}{line(17, 17, 26, 2, 0.5)}{line(24, 23, 12, 4)}</>) },
];

export default function Edit({ attributes, setAttributes, clientId }) {
	const { blockId, layout, mediaType, image, iconView, btn1Show, btn2Show } = attributes;
	const lay = layout || 'stacked';
	const media = mediaType || 'none';
	const view = iconView || 'default';
	const side = ['inline', 'media-left', 'media-right'].includes(lay);
	const mediaSide = lay === 'media-left' || lay === 'media-right';

	useEffect(() => {
		if (!blockId) {
			setAttributes({ blockId: 'shapeblock-cta-' + clientId.slice(0, 6) });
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

	// One button's content settings.
	const buttonPanel = (n) => {
		const p = `btn${n}`;
		const shown = n === 1 ? btn1Show !== false : !!btn2Show;
		return (
			<PanelBody title={n === 1 ? __('Primary Button', 'shapeblock') : __('Secondary Button', 'shapeblock')} initialOpen={n === 1}>
				<ToggleControl label={__('Show', 'shapeblock')} checked={shown} onChange={set(`${p}Show`)} __nextHasNoMarginBottom />
				{shown && (
					<>
						{text(__('Text', 'shapeblock'), `${p}Text`, __('You can also type it right on the button.', 'shapeblock'))}
						{text(__('Link', 'shapeblock'), `${p}Url`, __('Leave empty to show it without a link.', 'shapeblock'))}
						{toggle(__('Open in a New Tab', 'shapeblock'), `${p}NewTab`)}
						{toggle(__('Add rel="nofollow"', 'shapeblock'), `${p}Nofollow`)}
						{group(__('Style', 'shapeblock'), `${p}Style`, [['fill', __('Filled', 'shapeblock')], ['outline', __('Outline', 'shapeblock')], ['text', __('Text', 'shapeblock')]], n === 1 ? 'fill' : 'outline')}
						<IconPicker label={__('Icon', 'shapeblock')} value={attributes[`${p}Icon`]} onChange={set(`${p}Icon`)} />
						{attributes[`${p}Icon`] && attributes[`${p}Icon`] !== 'none' && group(__('Icon Position', 'shapeblock'), `${p}IconPos`, [['before', __('Before', 'shapeblock')], ['after', __('After', 'shapeblock')]], 'after')}
					</>
				)}
			</PanelBody>
		);
	};

	// --- Tab 1: Content -----------------------------------------------------------
	const contentTab = (
		<>
			<PanelBody title={__('Layout', 'shapeblock')} initialOpen={true}>
				<div className="shapeblock-cta-layouts" role="radiogroup" aria-label={__('Layout', 'shapeblock')}>
					{LAYOUTS.map((l) => (
						<button type="button" key={l.value} role="radio" aria-checked={lay === l.value} className={lay === l.value ? 'is-active' : ''} onClick={() => setAttributes({ layout: l.value })}>
							{l.svg}
							<span>{l.label}</span>
						</button>
					))}
				</div>
				{lay === 'cover' && !attributes.backgroundImage?.url && <p className="shapeblock-cta-note">{__('Choose the picture in Style › Background.', 'shapeblock')}</p>}
			</PanelBody>
			<PanelBody title={__('Image or Icon', 'shapeblock')} initialOpen={mediaSide}>
				{group(__('Show', 'shapeblock'), 'mediaType', [['none', __('None', 'shapeblock')], ['image', __('Image', 'shapeblock')], ['icon', __('Icon', 'shapeblock')]], 'none')}
				{media === 'image' && (
					<MediaUploadCheck>
						<MediaUpload
							onSelect={(m) => setAttributes({ image: { url: m.url, id: m.id, alt: m.alt || '' } })}
							allowedTypes={['image']}
							value={image?.id}
							render={({ open }) => (
								<div className="shapeblock-cta-media">
									{image?.url && <img src={image.url} alt="" />}
									<div>
										<Button variant="secondary" onClick={open}>{image?.url ? __('Replace Image', 'shapeblock') : __('Choose Image', 'shapeblock')}</Button>
										{image?.url && <Button variant="tertiary" isDestructive onClick={() => setAttributes({ image: { url: '', id: 0, alt: '' } })}>{__('Remove', 'shapeblock')}</Button>}
									</div>
								</div>
							)}
						/>
					</MediaUploadCheck>
				)}
				{media === 'image' && image?.url && <TextControl label={__('Alternative Text', 'shapeblock')} help={__('Describe the picture for people who cannot see it.', 'shapeblock')} value={image.alt || ''} onChange={(v) => setAttributes({ image: { ...image, alt: v } })} __next40pxDefaultSize __nextHasNoMarginBottom />}
				{media === 'icon' && <IconPicker label={__('Icon', 'shapeblock')} value={attributes.icon} onChange={set('icon')} />}
			</PanelBody>
			<PanelBody title={__('Text', 'shapeblock')} initialOpen={false}>
				<p className="shapeblock-cta-note">{__('Click any text on the preview to edit it there.', 'shapeblock')}</p>
				{text(__('Label', 'shapeblock'), 'eyebrow', __('A small line above the title. Leave empty to hide it.', 'shapeblock'))}
				{text(__('Title', 'shapeblock'), 'title')}
				<SelectControl label={__('Title HTML Tag', 'shapeblock')} value={attributes.titleTag || 'h2'} options={['h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'p', 'div'].map((t) => ({ value: t, label: t.toUpperCase() }))} onChange={set('titleTag')} __next40pxDefaultSize __nextHasNoMarginBottom />
				<TextareaControl label={__('Description', 'shapeblock')} value={attributes.description || ''} onChange={set('description')} __nextHasNoMarginBottom />
			</PanelBody>
			{buttonPanel(1)}
			{buttonPanel(2)}
			<PanelBody title={__('Link the Whole Box', 'shapeblock')} initialOpen={false}>
				{text(__('Link', 'shapeblock'), 'boxUrl', __('A click anywhere on the box opens it. The buttons keep their own links.', 'shapeblock'))}
				{attributes.boxUrl && toggle(__('Open in a New Tab', 'shapeblock'), 'boxNewTab')}
				{attributes.boxUrl && toggle(__('Add rel="nofollow"', 'shapeblock'), 'boxNofollow')}
			</PanelBody>
			<PanelBody title={__('Ribbon', 'shapeblock')} initialOpen={false}>
				{text(__('Text', 'shapeblock'), 'ribbonText', __('A short word across the corner, such as New or -20%. Leave empty to hide it.', 'shapeblock'))}
				{attributes.ribbonText && group(__('Corner', 'shapeblock'), 'ribbonPos', [['left', __('Left', 'shapeblock')], ['right', __('Right', 'shapeblock')]], 'right')}
			</PanelBody>
		</>
	);

	// --- Tab 2: Layout ------------------------------------------------------------
	const layoutTab = (
		<>
			<PanelBody title={__('Box', 'shapeblock')} initialOpen={true}>
				<ResponsiveWrapper label={__('Alignment', 'shapeblock')}>
					{(device) => group(__('Alignment', 'shapeblock'), getKey('align', device), [['left', __('Left', 'shapeblock')], ['center', __('Center', 'shapeblock')], ['right', __('Right', 'shapeblock')]], device === 'desktop' ? (lay === 'card' ? 'center' : 'left') : '', true)}
				</ResponsiveWrapper>
				{num(__('Content Width (px)', 'shapeblock'), 'contentWidth', 1400, 200)}
				{num(__('Minimum Height (px)', 'shapeblock'), 'minHeight', 1000)}
				{(lay === 'cover' || lay === 'stacked' || lay === 'card') && group(__('Content Position', 'shapeblock'), 'contentVAlign', [['top', __('Top', 'shapeblock')], ['center', __('Middle', 'shapeblock')], ['bottom', __('Bottom', 'shapeblock')]], 'center')}
				{side && (
					<SelectControl
						label={__('Stack in One Column On', 'shapeblock')}
						value={attributes.stackOn || 'mobile'}
						options={[
							{ value: 'tablet', label: __('Tablet and Mobile', 'shapeblock') },
							{ value: 'mobile', label: __('Mobile Only', 'shapeblock') },
							{ value: 'none', label: __('Never', 'shapeblock') },
						]}
						onChange={set('stackOn')}
						__next40pxDefaultSize
						__nextHasNoMarginBottom
					/>
				)}
				{padding(__('Padding', 'shapeblock'), 'padding')}
			</PanelBody>
			<PanelBody title={__('Spacing', 'shapeblock')} initialOpen={false}>
				{num(__('Space Between Parts (px)', 'shapeblock'), 'gap', 120)}
				{num(__('Space Under Label and Title (px)', 'shapeblock'), 'titleSpacing', 80)}
				{num(__('Space Between Buttons (px)', 'shapeblock'), 'buttonsGap', 80)}
			</PanelBody>
			{media !== 'none' && (
				<PanelBody title={media === 'image' ? __('Image', 'shapeblock') : __('Icon', 'shapeblock')} initialOpen={false}>
					{mediaSide && num(__('Width (%)', 'shapeblock'), 'mediaWidth', 90, 10)}
					{mediaSide && group(__('Vertical Position', 'shapeblock'), 'mediaVAlign', [['top', __('Top', 'shapeblock')], ['center', __('Middle', 'shapeblock')], ['bottom', __('Bottom', 'shapeblock')], ['stretch', __('Full', 'shapeblock')]], 'center')}
					{media === 'image' && num(__('Height (px)', 'shapeblock'), 'imageHeight', 900, 60)}
					{media === 'image' && group(__('Fit', 'shapeblock'), 'imageFit', [['cover', __('Fill', 'shapeblock')], ['contain', __('Whole Image', 'shapeblock')]], 'cover')}
					{media === 'icon' && num(__('Size (px)', 'shapeblock'), 'iconSize', 200, 10)}
				</PanelBody>
			)}
		</>
	);

	// --- Tab 3: Style -------------------------------------------------------------
	const buttonStyle = (n) => {
		const p = `btn${n}`;
		return (
			<TabPanel className="shapeblock-cta-state" activeClass="is-active" tabs={[{ name: 'normal', title: __('Normal', 'shapeblock') }, { name: 'hover', title: __('Hover', 'shapeblock') }]}>
				{(state) =>
					state.name === 'normal' ? (
						<>
							{color(__('Text Color', 'shapeblock'), `${p}Color`)}
							{bg(__('Background', 'shapeblock'), `${p}Bg`, `${p}BgGradient`)}
							{color(__('Border Color', 'shapeblock'), `${p}Border`)}
						</>
					) : (
						<>
							{color(__('Text Color', 'shapeblock'), `${p}HoverColor`)}
							{bg(__('Background', 'shapeblock'), `${p}HoverBg`, `${p}HoverBgGradient`)}
							{color(__('Border Color', 'shapeblock'), `${p}HoverBorder`)}
						</>
					)
				}
			</TabPanel>
		);
	};

	const styleTab = (
		<>
			<PanelBody title={__('Background', 'shapeblock')} initialOpen={true}>
				{bg(__('Color', 'shapeblock'), 'background', 'backgroundGradient')}
				<BackgroundImageControls attributes={attributes} setAttributes={setAttributes} />
				{bg(__('Overlay', 'shapeblock'), 'overlayColor', 'overlayGradient')}
				{single(__('Overlay Opacity (%)', 'shapeblock'), 'overlayOpacity', 100)}
			</PanelBody>
			<PanelBody title={__('Box', 'shapeblock')} initialOpen={false}>
				<BorderControl label={__('Border', 'shapeblock')} value={attributes.border} onChange={set('border')} />
				{num(__('Border Radius (px)', 'shapeblock'), 'radius', 120)}
				<BoxShadowControls label={__('Shadow', 'shapeblock')} value={attributes.boxShadow} onChange={set('boxShadow')} />
				<BoxShadowControls label={__('Shadow on Hover', 'shapeblock')} value={attributes.boxShadowHover} onChange={set('boxShadowHover')} />
				<SelectControl
					label={__('Hover Effect', 'shapeblock')}
					value={attributes.hoverEffect || 'none'}
					options={[
						{ value: 'none', label: __('None', 'shapeblock') },
						{ value: 'lift', label: __('Lift the Box', 'shapeblock') },
						{ value: 'zoom', label: __('Zoom the Picture', 'shapeblock') },
						{ value: 'grayscale', label: __('Gray Picture, Color on Hover', 'shapeblock') },
					]}
					onChange={set('hoverEffect')}
					__next40pxDefaultSize
					__nextHasNoMarginBottom
				/>
			</PanelBody>
			{attributes.eyebrow && (
				<PanelBody title={__('Label', 'shapeblock')} initialOpen={false}>
					{color(__('Color', 'shapeblock'), 'eyebrowColor')}
					{color(__('Background', 'shapeblock'), 'eyebrowBg')}
					{typo('eyebrowTypography')}
				</PanelBody>
			)}
			<PanelBody title={__('Title', 'shapeblock')} initialOpen={false}>
				{color(__('Color', 'shapeblock'), 'titleColor')}
				{typo('titleTypography')}
			</PanelBody>
			<PanelBody title={__('Description', 'shapeblock')} initialOpen={false}>
				{color(__('Color', 'shapeblock'), 'descColor')}
				{typo('descTypography')}
			</PanelBody>
			{(btn1Show !== false || btn2Show) && (
				<PanelBody title={__('Buttons', 'shapeblock')} initialOpen={false}>
					{typo('btnTypography')}
					{padding(__('Padding', 'shapeblock'), 'btnPadding')}
					{single(__('Border Radius (px)', 'shapeblock'), 'btnRadius', 60)}
					{single(__('Icon Spacing (px)', 'shapeblock'), 'btnIconGap', 40)}
					{btn1Show !== false && <p className="shapeblock-cta-subhead">{__('Primary Button', 'shapeblock')}</p>}
					{btn1Show !== false && buttonStyle(1)}
					{btn2Show && <p className="shapeblock-cta-subhead">{__('Secondary Button', 'shapeblock')}</p>}
					{btn2Show && buttonStyle(2)}
				</PanelBody>
			)}
			{media === 'image' && (
				<PanelBody title={__('Image', 'shapeblock')} initialOpen={false}>
					{single(__('Border Radius (px)', 'shapeblock'), 'imageRadius', 200)}
				</PanelBody>
			)}
			{media === 'icon' && (
				<PanelBody title={__('Icon', 'shapeblock')} initialOpen={false}>
					{group(__('View', 'shapeblock'), 'iconView', [['default', __('Default', 'shapeblock')], ['stacked', __('Stacked', 'shapeblock')], ['framed', __('Framed', 'shapeblock')]], 'default')}
					{color(__('Color', 'shapeblock'), 'iconColor')}
					{view === 'stacked' && bg(__('Background', 'shapeblock'), 'iconBg', 'iconBgGradient')}
					{view !== 'default' && single(__('Padding (px)', 'shapeblock'), 'iconPadding', 80)}
					{view !== 'default' && single(__('Border Radius (px)', 'shapeblock'), 'iconRadius', 200)}
				</PanelBody>
			)}
			{attributes.ribbonText && (
				<PanelBody title={__('Ribbon', 'shapeblock')} initialOpen={false}>
					{color(__('Text Color', 'shapeblock'), 'ribbonColor')}
					{color(__('Background', 'shapeblock'), 'ribbonBg')}
				</PanelBody>
			)}
		</>
	);

	// The texts are typed right on the preview.
	const inlineRef = useInlineText([
		{ selector: '.shapeblock-cta__eyebrow', save: (i, v) => setAttributes({ eyebrow: v }) },
		{ selector: '.shapeblock-cta__title', save: (i, v) => setAttributes({ title: v }) },
		{ selector: '.shapeblock-cta__desc', multiline: true, save: (i, v) => setAttributes({ description: v }) },
		{ selector: '.shapeblock-cta__btn--1 .shapeblock-cta__btn-text', save: (i, v) => setAttributes({ btn1Text: v }) },
		{ selector: '.shapeblock-cta__btn--2 .shapeblock-cta__btn-text', save: (i, v) => setAttributes({ btn2Text: v }) },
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
				<ServerSideRender block="shapeblock/call-to-action" attributes={attributes} httpMethod="POST" />
			</div>
		</div>
	);
}
