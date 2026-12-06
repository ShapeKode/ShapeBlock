import { __, _n, sprintf } from '@wordpress/i18n';
import { useEffect } from '@wordpress/element';
import { useSelect } from '@wordpress/data';
import ServerSideRender from '../../custom-components/ServerRender';
import {
	useBlockProps,
	InspectorControls,
	MediaUpload,
	MediaUploadCheck,
} from '@wordpress/block-editor';
import {
	PanelBody,
	SelectControl,
	ToggleControl,
	TextControl,
	BoxControl,
	Button,
	TabPanel,
	__experimentalDivider as Divider,
} from '@wordpress/components';

import BackgroundControl from '../../custom-components/BackgroundControl';
import BorderControl from '../../custom-components/BorderControl';
import BoxShadowControls from '../../custom-components/BoxShadowControls';
import ResponsiveWrapper from '../../custom-components/ResponsiveWrapper';
import AdvancedControls from '../../custom-components/AdvancedControls';

import './editor.scss';

/**
 * Thumbnail preview for one logo row.
 *
 * The URL is resolved from the attachment id on every render instead of being
 * saved into the block, so it always matches the logo the row currently points
 * at — replace the image or regenerate the site's sizes and the preview
 * follows. A logo that is not in the media library (or whose thumbnail has not
 * been generated) falls back to its own URL.
 */
function ItemThumb({ image, onClick }) {
	const id = image?.id;
	const thumb = useSelect(
		(select) => {
			if (!id) {
				return '';
			}
			const media = select('core').getMedia(id);
			return media?.media_details?.sizes?.thumbnail?.source_url || '';
		},
		[id]
	);

	// A row with no logo yet shows the same placeholder the canvas does, so the
	// row never looks blank while it waits to be filled in.
	const src = thumb || image?.url || window.shapeblockPlaceholder;
	if (!src) {
		return null;
	}
	const isPlaceholder = !thumb && !image?.url;
	const img = (
		<img
			src={src}
			alt=""
			style={{
				display: 'block',
				maxWidth: '100%',
				...(isPlaceholder ? { border: '1px solid #e0e0e0', borderRadius: '2px' } : {}),
			}}
		/>
	);

	// The preview is the obvious thing to click, so it opens the media library
	// itself rather than only labelling the button underneath it.
	if (!onClick) {
		return <div style={{ marginBottom: '6px' }}>{img}</div>;
	}
	return (
		<button
			type="button"
			onClick={onClick}
			aria-label={isPlaceholder ? __('Select logo', 'shapeblock') : __('Replace logo', 'shapeblock')}
			style={{ display: 'block', width: '100%', padding: 0, border: 0, background: 'none', cursor: 'pointer', marginBottom: '6px' }}
		>
			{img}
		</button>
	);
}

// Map a base attribute name to its per-device key (desktop uses the base name).
const getKey = (base, device) =>
	device === 'desktop' ? base : `${base}${device.charAt(0).toUpperCase() + device.slice(1)}`;

const SVG = (path) => (
	<svg width="24" height="24" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
		<path d={path} fill="currentColor" />
	</svg>
);
const ICON_UP = SVG('M12 6.6l-6 6 1.4 1.4 4.6-4.6 4.6 4.6 1.4-1.4z');
const ICON_DOWN = SVG('M12 15.4l6-6-1.4-1.4-4.6 4.6-4.6-4.6-1.4 1.4z');
const ICON_TRASH = SVG('M9 3v1H4v2h16V4h-5V3H9zM6 7l1 13h10l1-13H6zm4 2h1v9h-1V9zm3 0h1v9h-1V9z');
const ICON_ADD = SVG('M11 5v6H5v2h6v6h2v-6h6v-2h-6V5z');
const ICON_COPY = SVG('M5 4h10v2H7v10H5V4zM9 8h10v12H9V8zm2 2v8h6v-8h-6z');

// translators: %d: number of columns.
const COLS = ['1', '2', '3', '4', '5', '6'].map((n) => ({ label: sprintf(_n('%d Column', '%d Columns', Number(n), 'shapeblock'), Number(n)), value: n }));

const STATE_TABS = [
	{ name: 'normal', title: __('Normal', 'shapeblock') },
	{ name: 'hover', title: __('Hover', 'shapeblock') },
];

export default function Edit({ attributes, setAttributes, clientId }) {
	const { blockId, logos, hoverSwap, grayscale } = attributes;

	useEffect(() => {
		if (!blockId) {
			setAttributes({ blockId: 'shapeblock-clg-' + clientId.slice(0, 6) });
		}
	}, [blockId, clientId, setAttributes]);

	const items = Array.isArray(logos) ? logos : [];
	const update = (i, key, val) => setAttributes({ logos: items.map((it, idx) => (idx === i ? { ...it, [key]: val } : it)) });
	const add = () => setAttributes({ logos: [...items, { image: {}, link: '', linkNewTab: false, linkNofollow: false }] });
	const remove = (i) => setAttributes({ logos: items.filter((_, idx) => idx !== i) });
	// Several logos picked at once; the empty stand-ins a new block starts with make way for them.
	const addFromLibrary = (media) => {
		const picked = (Array.isArray(media) ? media : [media]).filter((m) => m && m.url).map((m) => ({ image: { id: m.id, url: m.url, alt: m.alt || '' }, link: '', linkNewTab: false, linkNofollow: false }));
		if (picked.length) {
			const kept = items.some((it) => it.image && it.image.url) ? items : [];
			setAttributes({ logos: [...kept, ...picked] });
		}
	};
	// Deep copy, so the clone's image object is not shared with the original.
	const duplicate = (i) => {
		const next = items.slice();
		next.splice(i + 1, 0, JSON.parse(JSON.stringify(items[i])));
		setAttributes({ logos: next });
	};
	const move = (i, dir) => {
		const t = i + dir;
		if (t < 0 || t >= items.length) return;
		const next = items.slice();
		const [m] = next.splice(i, 1);
		next.splice(t, 0, m);
		setAttributes({ logos: next });
	};

	const bg = (label, c, g) => (
		<BackgroundControl label={label} colorValue={attributes[c]} gradientValue={attributes[g]} onColorChange={(v) => setAttributes({ [c]: v && typeof v === 'object' ? v.hex : v || '' })} onGradientChange={(v) => setAttributes({ [g]: v || '' })} />
	);
	const box = (label, key) => <BoxControl label={label} values={attributes[key]} onChange={(v) => setAttributes({ [key]: v })} />;
	const num = (label, key) => <TextControl label={label} type="number" value={attributes[key]} onChange={(v) => setAttributes({ [key]: v })} __next40pxDefaultSize __nextHasNoMarginBottom />;
	// Responsive variants — a device switcher above the control, editing the
	// matching per-device attribute (base / baseTablet / baseMobile).
	const respBox = (label, base) => (
		<ResponsiveWrapper label={label}>
			{(device) => <BoxControl label="" values={attributes[getKey(base, device)]} onChange={(v) => setAttributes({ [getKey(base, device)]: v })} />}
		</ResponsiveWrapper>
	);
	const respNum = (label, base) => (
		<ResponsiveWrapper label={label}>
			{(device) => {
				const k = getKey(base, device);
				return <TextControl type="number" value={attributes[k]} onChange={(v) => setAttributes({ [k]: v })} __next40pxDefaultSize __nextHasNoMarginBottom />;
			}}
		</ResponsiveWrapper>
	);

	// --- Tab 1: Settings (content & behavior) ---------------------------------
	const settingsTab = (
		<>
			<PanelBody title={__('Logo Settings', 'shapeblock')} initialOpen={true}>
				{items.map((item, index) => (
					<div className="shapeblock-clg-repeater-item" key={index}>
						<div className="shapeblock-clg-repeater-head">
							<strong>{__('Logo', 'shapeblock')} #{index + 1}</strong>
							<div>
								<Button icon={ICON_UP} label={__('Move up', 'shapeblock')} onClick={() => move(index, -1)} disabled={index === 0} size="small" />
								<Button icon={ICON_DOWN} label={__('Move down', 'shapeblock')} onClick={() => move(index, 1)} disabled={index === items.length - 1} size="small" />
								<Button icon={ICON_COPY} label={__('Duplicate', 'shapeblock')} onClick={() => duplicate(index)} size="small" />
								<Button icon={ICON_TRASH} label={__('Remove', 'shapeblock')} onClick={() => remove(index)} isDestructive size="small" />
							</div>
						</div>
						<MediaUploadCheck>
							<MediaUpload
								onSelect={(media) => update(index, 'image', { id: media.id, url: media.url, alt: media.alt })}
								allowedTypes={['image']}
								value={item.image?.id}
								render={({ open }) => (
									<div style={{ marginBottom: '8px' }}>
										<ItemThumb image={item.image} onClick={open} />
										<Button variant="secondary" size="small" onClick={open}>{item.image?.url ? __('Replace Logo', 'shapeblock') : __('Select Logo', 'shapeblock')}</Button>
									</div>
								)}
							/>
						</MediaUploadCheck>
						{hoverSwap && (
							<MediaUploadCheck>
								<MediaUpload
									onSelect={(media) => update(index, 'hoverImage', { id: media.id, url: media.url, alt: media.alt })}
									allowedTypes={['image']}
									value={item.hoverImage?.id}
									render={({ open }) => (
										<div style={{ marginBottom: '8px' }}>
											<div style={{ fontSize: '11px', fontWeight: 500, textTransform: 'uppercase', margin: '4px 0' }}>{__('Hover Image', 'shapeblock')}</div>
											<ItemThumb image={item.hoverImage} onClick={open} />
											<Button variant="secondary" size="small" onClick={open}>{item.hoverImage?.url ? __('Replace Hover Image', 'shapeblock') : __('Select Hover Image', 'shapeblock')}</Button>
											{item.hoverImage?.url && (
												<Button variant="link" isDestructive size="small" onClick={() => update(index, 'hoverImage', {})} style={{ marginLeft: '8px' }}>{__('Remove', 'shapeblock')}</Button>
											)}
										</div>
									)}
								/>
							</MediaUploadCheck>
						)}
						<TextControl label={__('Link', 'shapeblock')} value={item.link || ''} onChange={(v) => update(index, 'link', v)} placeholder="https://example.com" __next40pxDefaultSize __nextHasNoMarginBottom />
						{item.link && (
							<>
								<ToggleControl label={__('Open in new tab', 'shapeblock')} checked={!!item.linkNewTab} onChange={(v) => update(index, 'linkNewTab', v)} __nextHasNoMarginBottom />
								<ToggleControl label={__('Add nofollow', 'shapeblock')} checked={!!item.linkNofollow} onChange={(v) => update(index, 'linkNofollow', v)} __nextHasNoMarginBottom />
							</>
						)}
					</div>
				))}
				<MediaUploadCheck>
					<MediaUpload
						multiple
						gallery={false}
						allowedTypes={['image']}
						onSelect={addFromLibrary}
						render={({ open }) => (
							<Button variant="primary" onClick={open} icon={ICON_ADD}>{__('Add Logos', 'shapeblock')}</Button>
						)}
					/>
				</MediaUploadCheck>
				<Button variant="secondary" onClick={add} style={{ marginLeft: '8px' }}>{__('Add Empty Logo', 'shapeblock')}</Button>
				<Divider />
				<ToggleControl label={__('Image Hover Swap Effect', 'shapeblock')} help={__('On hover the logo slides away and a second image slides in. Pick that image per logo above (the logo itself is used when none is set).', 'shapeblock')} checked={hoverSwap} onChange={(v) => setAttributes({ hoverSwap: v })} __nextHasNoMarginBottom />
			</PanelBody>
		</>
	);

	// --- Tab 2: Layout (columns & item size) ----------------------------------
	const layoutTab = (
		<PanelBody title={__('Columns', 'shapeblock')} initialOpen={true}>
			{respNum(__('Image Width (px)', 'shapeblock'), 'imageWidth')}
			<SelectControl label={__('Columns', 'shapeblock')} value={attributes.columns} options={COLS} onChange={(v) => setAttributes({ columns: v })} __next40pxDefaultSize __nextHasNoMarginBottom />
			<SelectControl label={__('Columns (Tablet)', 'shapeblock')} value={attributes.columnsTablet} options={COLS} onChange={(v) => setAttributes({ columnsTablet: v })} __next40pxDefaultSize __nextHasNoMarginBottom />
			<SelectControl label={__('Columns (Mobile)', 'shapeblock')} value={attributes.columnsMobile} options={COLS} onChange={(v) => setAttributes({ columnsMobile: v })} __next40pxDefaultSize __nextHasNoMarginBottom />
			{respNum(__('Item Max Width (px)', 'shapeblock'), 'itemWidth')}
			{respNum(__('Item Height (px)', 'shapeblock'), 'itemHeight')}
			{box(__('Item Space', 'shapeblock'), 'itemSpace')}
		</PanelBody>
	);

	// --- Tab 3: Style (appearance & hover effects) ----------------------------
	const styleTab = (
		<PanelBody title={__('Item', 'shapeblock')} initialOpen={true}>
			<ToggleControl label={__('Image Grayscale', 'shapeblock')} checked={grayscale} onChange={(v) => setAttributes({ grayscale: v })} __nextHasNoMarginBottom />
			{grayscale && (
				<SelectControl
					label={__('Grayscale', 'shapeblock')}
					value={attributes.grayscaleOption}
					options={[
						{ label: __('Default Grayscale', 'shapeblock'), value: 'normal_grayscale' },
						{ label: __('Hover Grayscale', 'shapeblock'), value: 'hover_grayscale' },
						{ label: __('Hover to Default Image', 'shapeblock'), value: 'hover_to_default' },
					]}
					onChange={(v) => setAttributes({ grayscaleOption: v })}
					__next40pxDefaultSize
					__nextHasNoMarginBottom
				/>
			)}
			<Divider />
			{box(__('Border Radius', 'shapeblock'), 'itemRadius')}
			{respBox(__('Padding', 'shapeblock'), 'itemPadding')}
			{num(__('Transition (seconds)', 'shapeblock'), 'transition')}
			<Divider />
			<TabPanel tabs={STATE_TABS}>
				{(tab) =>
					tab.name === 'normal' ? (
						<>
							{bg(__('Item Background', 'shapeblock'), 'itemBg', 'itemBgGradient')}
							<BorderControl label={__('Border', 'shapeblock')} value={attributes.itemBorder} onChange={(v) => setAttributes({ itemBorder: v })} />
							<BoxShadowControls label={__('Box Shadow', 'shapeblock')} value={attributes.itemBoxShadow} onChange={(v) => setAttributes({ itemBoxShadow: v })} />
							{num(__('Opacity (0–1)', 'shapeblock'), 'itemOpacity')}
							{!hoverSwap && num(__('Transform Scale (e.g. 1)', 'shapeblock'), 'itemScale')}
						</>
					) : (
						<>
							{bg(__('Item Hover Background', 'shapeblock'), 'itemHoverBg', 'itemHoverBgGradient')}
							<BorderControl label={__('Border', 'shapeblock')} value={attributes.itemHoverBorder} onChange={(v) => setAttributes({ itemHoverBorder: v })} />
							<BoxShadowControls label={__('Box Shadow', 'shapeblock')} value={attributes.itemHoverBoxShadow} onChange={(v) => setAttributes({ itemHoverBoxShadow: v })} />
							{num(__('Opacity (0–1)', 'shapeblock'), 'itemHoverOpacity')}
							{!hoverSwap && num(__('Transform Scale (e.g. 1.1)', 'shapeblock'), 'itemHoverScale')}
						</>
					)
				}
			</TabPanel>
		</PanelBody>
	);

	return (
		<div {...useBlockProps()}>
			<InspectorControls>
				<TabPanel
					className="shapeblock-inspector-tabs"
					activeClass="is-active"
					tabs={[
						{ name: 'settings', title: __('Settings', 'shapeblock') },
						{ name: 'layout', title: __('Layout', 'shapeblock') },
						{ name: 'style', title: __('Style', 'shapeblock') },
						{ name: 'advanced', title: __('Advanced', 'shapeblock') },
					]}
				>
					{(tab) => (
						tab.name === 'settings' ? settingsTab :
						tab.name === 'advanced' ? <AdvancedControls attributes={attributes} setAttributes={setAttributes} /> :
						tab.name === 'layout' ? layoutTab :
						styleTab
					)}
				</TabPanel>
			</InspectorControls>

			<ServerSideRender block="shapeblock/clients-logo-grid" attributes={attributes} httpMethod="POST" />
		</div>
	);
}
