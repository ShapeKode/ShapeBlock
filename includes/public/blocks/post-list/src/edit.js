import { __ } from '@wordpress/i18n';
import { useEffect } from '@wordpress/element';
import { useSelect } from '@wordpress/data';
import { store as coreStore } from '@wordpress/core-data';
import { useBlockProps, InspectorControls } from '@wordpress/block-editor';
import {
	PanelBody,
	SelectControl,
	RangeControl,
	ToggleControl,
	TabPanel,
	__experimentalToggleGroupControl as ToggleGroupControl,
	__experimentalToggleGroupControlOption as ToggleGroupControlOption,
} from '@wordpress/components';

import ServerSideRender from '../../custom-components/ServerRender';
import ColorPopover from '../../custom-components/ColorPopover';
import SpacingControl from '../../custom-components/SpacingControl';
import TypographyControls from '../../custom-components/TypographyControls';
import ResponsiveWrapper from '../../custom-components/ResponsiveWrapper';
import AdvancedControls from '../../custom-components/AdvancedControls';
import CategorySelect from './category-select';
import './editor.scss';

// Desktop keeps the base key; tablet / mobile append a suffix (e.g. imageWidthMobile).
const getKey = (base, device) =>
	device === 'desktop' ? base : `${base}${device.charAt(0).toUpperCase() + device.slice(1)}`;

export default function Edit({ attributes, setAttributes, clientId }) {
	const { blockId, layout = 'image-left' } = attributes;

	useEffect(() => {
		if (!blockId) {
			setAttributes({ blockId: 'shapeblock-post-list-' + clientId.slice(0, 6) });
		}
	}, [blockId, clientId, setAttributes]);

	const categories = useSelect((select) => select(coreStore).getEntityRecords('taxonomy', 'category', { per_page: -1, _fields: 'id,name,count' }) || [], []);
	const imageSizes = useSelect((select) => select('core/block-editor').getSettings().imageSizes || [], []);

	const set = (key) => (v) => setAttributes({ [key]: v });
	const toggle = (label, key) => <ToggleControl label={label} checked={!!attributes[key]} onChange={set(key)} __nextHasNoMarginBottom />;
	const color = (label, key) => <ColorPopover label={label} color={attributes[key]} onChange={(v) => setAttributes({ [key]: v || '' })} />;
	const select = (label, key, options) => <SelectControl label={label} value={attributes[key]} options={options} onChange={set(key)} __next40pxDefaultSize __nextHasNoMarginBottom />;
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
	const num = (label, key, max = 100, min = 0) => <ResponsiveWrapper label={label}>{(device) => slider(getKey(key, device), max, min)}</ResponsiveWrapper>;
	const typo = (key) => (
		<ResponsiveWrapper label={__('Typography', 'shapeblock')}>
			{(device) => <TypographyControls attributes={attributes} setAttributes={setAttributes} attributeKey={getKey(key, device)} />}
		</ResponsiveWrapper>
	);

	const hasImage = layout === 'image-left' || layout === 'image-right';

	const contentTab = (
		<>
			<PanelBody title={__('Posts', 'shapeblock')} initialOpen={true}>
				<RangeControl label={__('Number of Posts', 'shapeblock')} value={attributes.perPage} onChange={(v) => setAttributes({ perPage: v || 1 })} min={1} max={20} __next40pxDefaultSize __nextHasNoMarginBottom />
				<CategorySelect label={__('Categories', 'shapeblock')} categories={categories} value={attributes.categories} onChange={set('categories')} />
				<p className="components-base-control__help">{__('Leave empty to show posts from every category.', 'shapeblock')}</p>
				{select(__('Order By', 'shapeblock'), 'orderBy', [
					{ label: __('Newest first (date)', 'shapeblock'), value: 'date' },
					{ label: __('Last updated', 'shapeblock'), value: 'modified' },
					{ label: __('Title', 'shapeblock'), value: 'title' },
					{ label: __('Most comments', 'shapeblock'), value: 'comment_count' },
					{ label: __('Random', 'shapeblock'), value: 'rand' },
				])}
				{select(__('Order', 'shapeblock'), 'order', [
					{ label: __('Descending', 'shapeblock'), value: 'desc' },
					{ label: __('Ascending', 'shapeblock'), value: 'asc' },
				])}
				<RangeControl label={__('Skip the First Posts', 'shapeblock')} help={__('For example 1 to start from the second newest post.', 'shapeblock')} value={attributes.offset} onChange={(v) => setAttributes({ offset: v || 0 })} min={0} max={20} __next40pxDefaultSize __nextHasNoMarginBottom />
				{toggle(__('Leave Out the Post Being Read', 'shapeblock'), 'excludeCurrent')}
			</PanelBody>
			<PanelBody title={__('Layout', 'shapeblock')} initialOpen={true}>
				<div className="shapeblock-caps-label">
					<ToggleGroupControl label={__('Layout', 'shapeblock')} value={layout} onChange={set('layout')} isBlock __next40pxDefaultSize __nextHasNoMarginBottom>
						<ToggleGroupControlOption value="image-left" label={__('Image Left', 'shapeblock')} />
						<ToggleGroupControlOption value="image-right" label={__('Image Right', 'shapeblock')} />
						<ToggleGroupControlOption value="text" label={__('Text', 'shapeblock')} />
						<ToggleGroupControlOption value="numbered" label={__('Numbered', 'shapeblock')} />
					</ToggleGroupControl>
				</div>
				{num(__('Columns', 'shapeblock'), 'columns', 4, 1)}
				{hasImage && select(__('Image Size', 'shapeblock'), 'imageSize', [...imageSizes.map((s) => ({ label: s.name, value: s.slug })), ...(imageSizes.some((s) => s.slug === 'full') ? [] : [{ label: __('Full Size', 'shapeblock'), value: 'full' }])])}
				{select(__('Title HTML Tag', 'shapeblock'), 'titleTag', ['h2', 'h3', 'h4', 'h5', 'h6', 'p', 'div'].map((t) => ({ label: t.toUpperCase(), value: t })))}
				<SelectControl
					label={__('Title Lines (cut longer titles)', 'shapeblock')}
					value={String(attributes.titleLines || 0)}
					options={[{ label: __('No limit', 'shapeblock'), value: '0' }, { label: '1', value: '1' }, { label: '2', value: '2' }, { label: '3', value: '3' }, { label: '4', value: '4' }]}
					onChange={(v) => setAttributes({ titleLines: parseInt(v, 10) || 0 })}
					__next40pxDefaultSize
					__nextHasNoMarginBottom
				/>
			</PanelBody>
			<PanelBody title={__('Show', 'shapeblock')} initialOpen={false}>
				{toggle(__('Category', 'shapeblock'), 'showCategory')}
				{toggle(__('Date', 'shapeblock'), 'showDate')}
				{toggle(__('Author', 'shapeblock'), 'showAuthor')}
				{toggle(__('Excerpt', 'shapeblock'), 'showExcerpt')}
				{attributes.showExcerpt && <RangeControl label={__('Excerpt Length (words)', 'shapeblock')} value={attributes.excerptLength} onChange={(v) => setAttributes({ excerptLength: v || 14 })} min={4} max={60} __next40pxDefaultSize __nextHasNoMarginBottom />}
				{toggle(__('Line Between Posts', 'shapeblock'), 'showDivider')}
			</PanelBody>
		</>
	);

	const styleTab = (
		<>
			<PanelBody title={__('List', 'shapeblock')} initialOpen={true}>
				{num(__('Space Between Posts (px)', 'shapeblock'), 'itemGap', 80)}
				{attributes.showDivider && color(__('Line Color', 'shapeblock'), 'dividerColor')}
				{color(__('Post Background', 'shapeblock'), 'itemBg')}
				<ResponsiveWrapper label={__('Post Padding', 'shapeblock')}>
					{(device) => <SpacingControl values={attributes[getKey('itemPadding', device)]} onChange={(v) => setAttributes({ [getKey('itemPadding', device)]: v })} />}
				</ResponsiveWrapper>
				<p className="components-base-control__label">{__('Post Corner Radius (px)', 'shapeblock')}</p>
				{slider('itemRadius', 40)}
			</PanelBody>
			{hasImage && (
				<PanelBody title={__('Image', 'shapeblock')} initialOpen={false}>
					{num(__('Width (px)', 'shapeblock'), 'imageWidth', 400, 40)}
					{select(__('Shape', 'shapeblock'), 'imageRatio', [
						{ label: __('Square (1:1)', 'shapeblock'), value: '1/1' },
						{ label: '4:3', value: '4/3' },
						{ label: '3:2', value: '3/2' },
						{ label: '16:9', value: '16/9' },
						{ label: __('Portrait (3:4)', 'shapeblock'), value: '3/4' },
						{ label: __('Original', 'shapeblock'), value: '' },
					])}
					<p className="components-base-control__label">{__('Corner Radius (px)', 'shapeblock')}</p>
					{slider('imageRadius', 100)}
					{num(__('Space Beside the Image (px)', 'shapeblock'), 'imageGap', 60)}
					{toggle(__('Zoom on Hover', 'shapeblock'), 'imageZoom')}
				</PanelBody>
			)}
			{layout === 'numbered' && (
				<PanelBody title={__('Number', 'shapeblock')} initialOpen={false}>
					{color(__('Color', 'shapeblock'), 'numberColor')}
					<p className="components-base-control__label">{__('Size (px)', 'shapeblock')}</p>
					{slider('numberSize', 80, 12)}
				</PanelBody>
			)}
			<PanelBody title={__('Title', 'shapeblock')} initialOpen={false}>
				{color(__('Color', 'shapeblock'), 'titleColor')}
				{color(__('Hover Color', 'shapeblock'), 'titleHoverColor')}
				{typo('titleTypography')}
			</PanelBody>
			<PanelBody title={__('Category, Date and Author', 'shapeblock')} initialOpen={false}>
				{color(__('Text Color', 'shapeblock'), 'metaColor')}
				{color(__('Category Color', 'shapeblock'), 'categoryColor')}
				<p className="components-base-control__help">{__('Empty: the color set for the category under Posts › Categories, or your primary color.', 'shapeblock')}</p>
				{typo('metaTypography')}
			</PanelBody>
			{attributes.showExcerpt && (
				<PanelBody title={__('Excerpt', 'shapeblock')} initialOpen={false}>
					{color(__('Color', 'shapeblock'), 'excerptColor')}
					{typo('excerptTypography')}
				</PanelBody>
			)}
		</>
	);

	return (
		<div {...useBlockProps()}>
			<InspectorControls>
				<TabPanel
					className="shapeblock-inspector-tabs"
					activeClass="is-active"
					tabs={[
						{ name: 'content', title: __('Content', 'shapeblock') },
						{ name: 'style', title: __('Style', 'shapeblock') },
						{ name: 'advanced', title: __('Advanced', 'shapeblock') },
					]}
				>
					{(tab) => (tab.name === 'content' ? contentTab : tab.name === 'style' ? styleTab : <AdvancedControls attributes={attributes} setAttributes={setAttributes} />)}
				</TabPanel>
			</InspectorControls>
			<ServerSideRender block="shapeblock/post-list" attributes={attributes} httpMethod="POST" />
		</div>
	);
}
