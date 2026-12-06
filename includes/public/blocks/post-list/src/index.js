import { registerBlockType } from '@wordpress/blocks';

import './style.scss';

import Edit from './edit';
import save from './save';
import metadata from './block.json';

const shapeblockIcon = (
	<svg width="100" height="100" viewBox="0 0 100 100" fill="none" xmlns="http://www.w3.org/2000/svg">
		<rect x="8" y="10" width="26" height="22" rx="5" stroke="#a216ff" strokeWidth="6" />
		<rect x="8" y="39" width="26" height="22" rx="5" stroke="#a216ff" strokeWidth="6" />
		<rect x="8" y="68" width="26" height="22" rx="5" stroke="#a216ff" strokeWidth="6" />
		<path d="M46 16h44M46 27h28M46 45h44M46 56h28M46 74h44M46 85h28" stroke="#a216ff" strokeWidth="6" strokeLinecap="round" />
	</svg>
);

registerBlockType(metadata.name, {
	icon: shapeblockIcon,
	edit: Edit,
	save,
});
