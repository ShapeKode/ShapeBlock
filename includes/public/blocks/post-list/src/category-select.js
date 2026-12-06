import { __, sprintf } from '@wordpress/i18n';
import { useState } from '@wordpress/element';
import { decodeEntities } from '@wordpress/html-entities';
import { Dropdown, Icon } from '@wordpress/components';

/**
 * Categories picker: the chosen ones show as chips (each with a remove button),
 * and the dropdown has a search box, post counts, and Select all / Clear.
 * Values are category IDs as strings.
 */
export default function CategorySelect({ label, categories, value, onChange }) {
	const [search, setSearch] = useState('');
	const chosen = (value || []).map(String);
	const list = categories.map((c) => ({ id: String(c.id), name: decodeEntities(c.name), count: c.count || 0 }));
	const chosenList = list.filter((c) => chosen.includes(c.id));
	const q = search.trim().toLowerCase();
	const shown = q ? list.filter((c) => c.name.toLowerCase().includes(q)) : list;
	const toggle = (id) => onChange(chosen.includes(id) ? chosen.filter((c) => c !== id) : [...chosen, id]);

	return (
		<div className="shapeblock-catsel">
			<p className="shapeblock-catsel__label">{label}</p>
			<Dropdown
				className="shapeblock-catsel__dropdown"
				contentClassName="shapeblock-catsel__popover"
				popoverProps={{ placement: 'bottom-start' }}
				onClose={() => setSearch('')}
				renderToggle={({ isOpen, onToggle }) => (
					<div
						className={'shapeblock-catsel__field' + (isOpen ? ' is-open' : '')}
						role="button"
						tabIndex={0}
						aria-expanded={isOpen}
						onClick={onToggle}
						onKeyDown={(e) => {
							if (e.key === 'Enter' || e.key === ' ' || e.key === 'ArrowDown') {
								e.preventDefault();
								onToggle();
							}
						}}
					>
						{chosenList.length ? (
							<span className="shapeblock-catsel__chips">
								{chosenList.map((c) => (
									<span key={c.id} className="shapeblock-catsel__chip">
										{c.name}
										<button
											type="button"
											className="shapeblock-catsel__chip-x"
											aria-label={sprintf(/* translators: %s: category name */ __('Remove %s', 'shapeblock'), c.name)}
											onClick={(e) => {
												e.stopPropagation();
												toggle(c.id);
											}}
										>
											<Icon icon="no-alt" size={14} />
										</button>
									</span>
								))}
							</span>
						) : (
							<span className="shapeblock-catsel__placeholder">{__('All categories', 'shapeblock')}</span>
						)}
						<Icon className="shapeblock-catsel__arrow" icon={isOpen ? 'arrow-up-alt2' : 'arrow-down-alt2'} size={16} />
					</div>
				)}
				renderContent={() => (
					<div className="shapeblock-catsel__menu">
						<input
							type="search"
							className="shapeblock-catsel__search"
							placeholder={__('Search categories', 'shapeblock')}
							value={search}
							onChange={(e) => setSearch(e.target.value)}
							autoFocus // eslint-disable-line jsx-a11y/no-autofocus
						/>
						<div className="shapeblock-catsel__actions">
							<button type="button" onClick={() => onChange(list.map((c) => c.id))}>{__('Select all', 'shapeblock')}</button>
							<button type="button" onClick={() => onChange([])} disabled={!chosen.length}>{__('Clear', 'shapeblock')}</button>
						</div>
						<ul className="shapeblock-catsel__options" role="listbox" aria-multiselectable="true">
							{shown.map((c) => {
								const on = chosen.includes(c.id);
								return (
									<li key={c.id}>
										<button type="button" role="option" aria-selected={on} className={'shapeblock-catsel__option' + (on ? ' is-selected' : '')} onClick={() => toggle(c.id)}>
											<span className="shapeblock-catsel__check">{on && <Icon icon="yes" size={16} />}</span>
											<span className="shapeblock-catsel__name">{c.name}</span>
											<span className="shapeblock-catsel__count">{c.count}</span>
										</button>
									</li>
								);
							})}
						</ul>
						{!shown.length && <p className="shapeblock-catsel__empty">{__('No categories found.', 'shapeblock')}</p>}
					</div>
				)}
			/>
		</div>
	);
}
