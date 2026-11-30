import { registerBlockType } from '@wordpress/blocks';

import './style.scss';

import Edit from './edit';
import save from './save';
import metadata from './block.json';

const shapeblockIcon = (
	<svg width="100" height="100" viewBox="0 0 100 100" fill="none" xmlns="http://www.w3.org/2000/svg">
		<rect x="8" y="18" width="84" height="64" rx="10" stroke="#a216ff" strokeWidth="6" />
		<rect x="22" y="34" width="40" height="8" rx="4" fill="#a216ff" />
		<rect x="22" y="48" width="56" height="6" rx="3" fill="#a216ff" opacity="0.5" />
		<rect x="22" y="60" width="26" height="12" rx="6" fill="#a216ff" />
	</svg>
);

registerBlockType(metadata.name, {
	icon: shapeblockIcon,
	edit: Edit,
	save,
});
