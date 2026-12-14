// Opening map properties must work without the jQuery 3 trim helper.
'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {JSDOM} = require('jsdom');

const dom = new JSDOM(`<div id="dlgMapProperties"><form>
	<select id="map_bgfile" name="map_bgfile">
		<option value="--NONE--"> None </option>
		<option value="sky.png" selected data-description="Blue" data-imagesrc="images/sky.png"> Sky </option>
	</select>
</form></div>`, {runScripts: 'outside-only', pretendToBeVisual: true});
const w = dom.window;
try {
	const dir = process.env.CACTI_JS_DIR;
	w.eval(fs.readFileSync(process.env.CACTI_TEST_JQUERY || path.join(dir, 'jquery.js'), 'utf8'));
	const $ = w.$;
	delete $.trim;
	w.eval(fs.readFileSync(path.join(dir, 'jquery-ui.js'), 'utf8'));
	for (const name of ['editor.dialogs.js', 'jquery.ddslick.js']) {
		w.eval(fs.readFileSync(path.join(__dirname, '../../js', name), 'utf8'));
	}
	w.mapmode = w.wmResetActionHelp = () => {};
	w.show_dialog('dlgMapProperties');
	assert.equal($('.dd-selected-text').text(), 'Sky');
	assert.equal($('.dd-selected-image').attr('src'), 'images/sky.png');
	assert.equal($('.dd-selected-description').text(), 'Blue');
	assert.equal($('form').serialize(), 'map_bgfile=sky.png');
	$('#map_bgfile').ddslick('select', {index: 0});
	w.hide_dialog('dlgMapProperties');
	w.show_dialog('dlgMapProperties');
	assert.equal($('.dd-container').length, 1);
	assert.equal($('.dd-selected-text').text(), 'None');
	assert.equal($('form').serialize(), 'map_bgfile=--NONE--');
	$('#map_bgfile').ddslick('destroy');
	assert.equal($('#map_bgfile option').length, 2);
	assert.equal($('#map_bgfile').val(), '--NONE--');
	assert.equal($.trim, undefined);
} finally {
	w.close();
}
console.log('PASS: map background retains previews and selection without $.trim');
