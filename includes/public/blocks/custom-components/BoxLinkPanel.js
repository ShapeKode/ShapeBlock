/**
 * Link panel of the Row and Column blocks: one link for the whole box. On the
 * site the box is clickable everywhere; links, buttons and fields inside it
 * keep their own click (Helper::box_link_html() and the blocks' style.scss).
 */
import { __ } from '@wordpress/i18n';
import { PanelBody, TextControl, ToggleControl } from '@wordpress/components';

export default function BoxLinkPanel({ attributes, setAttributes }) {
	const { linkUrl = '', linkTarget = false, linkNofollow = false, linkLabel = '' } = attributes;
	return (
		<PanelBody title={__('Link', 'shapeblock')} initialOpen={!!linkUrl}>
			<TextControl
				label={__('Link URL', 'shapeblock')}
				help={__('Makes the whole box clickable on the site. Links and buttons inside it still open their own page.', 'shapeblock')}
				type="url"
				value={linkUrl}
				onChange={(v) => setAttributes({ linkUrl: v })}
				__next40pxDefaultSize
				__nextHasNoMarginBottom
			/>
			{linkUrl !== '' && (
				<>
					<ToggleControl label={__('Open in new tab', 'shapeblock')} checked={!!linkTarget} onChange={(v) => setAttributes({ linkTarget: v })} __nextHasNoMarginBottom />
					<ToggleControl label={__('Add nofollow', 'shapeblock')} checked={!!linkNofollow} onChange={(v) => setAttributes({ linkNofollow: v })} __nextHasNoMarginBottom />
					<TextControl
						label={__('Link Label', 'shapeblock')}
						help={__('What screen readers say for this link, such as "Read the ShapeBlock story". The link address is used when empty.', 'shapeblock')}
						value={linkLabel}
						onChange={(v) => setAttributes({ linkLabel: v })}
						__next40pxDefaultSize
						__nextHasNoMarginBottom
					/>
				</>
			)}
		</PanelBody>
	);
}
