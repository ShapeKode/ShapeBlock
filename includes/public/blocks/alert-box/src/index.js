import { registerBlockType } from '@wordpress/blocks';

import './style.scss';

import Edit from './edit';
import save from './save';
import metadata from './block.json';

const shapeblockIcon = (
	<svg width="100" height="100" viewBox="0 0 100 100" fill="none" xmlns="http://www.w3.org/2000/svg">
		<rect x="8" y="24" width="84" height="52" rx="10" stroke="#a216ff" strokeWidth="6" />
		<circle cx="28" cy="50" r="9" fill="#a216ff" />
		<rect x="44" y="39" width="26" height="7" rx="3.5" fill="#a216ff" />
		<rect x="44" y="54" width="36" height="6" rx="3" fill="#a216ff" opacity="0.5" />
	</svg>
);

registerBlockType(metadata.name, {
	icon: shapeblockIcon,
	edit: Edit,
	save,
});
