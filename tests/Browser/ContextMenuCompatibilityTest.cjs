// Exercise the bundled widget without the helpers removed in jQuery 4.
const {JSDOM} = require('jsdom');
const jquery = require('jquery');
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
(async () => {
 const dom = new JSDOM('<div id="map"><span id="link">Link</span></div>', {runScripts:'outside-only',pretendToBeVisual:true});
 const w = dom.window;
 if (process.env.CACTI_TEST_JQUERY) {
  w.eval(fs.readFileSync(process.env.CACTI_TEST_JQUERY, 'utf8'));
 } else {
  w.$ = w.jQuery = jquery(w);
 }
 const $ = w.jQuery;
 w.eval(fs.readFileSync(path.join(process.env.CACTI_JS_DIR, 'jquery-ui.js'), 'utf8'));
 delete $.isArray;
 delete $.isFunction;
 w.eval(fs.readFileSync(path.join(__dirname, '../../js/jquery.ui-contextmenu.js'), 'utf8'));
 let positioned = 0, selected = 0;
 $('#map').contextmenu({
  delegate: '#link',
  menu: [{title:'Actions',cmd:'parent',children:[{title:'Properties',cmd:'properties',action:()=>selected++}]}],
  position: () => { positioned++; return {my:'left top',at:'left bottom',of:$('#link')}; },
  beforeOpen: (event, ui) => { ui.result = $.Deferred().resolve().promise(); }
 });
 $('#map').contextmenu('open', $('#link'));
 assert.equal(positioned, 1);
 assert.match($('#map').contextmenu('getMenu').text(), /Properties/);
 $('#map').contextmenu('setEntry', 'parent', {title:'Updated',children:[{title:'Edit',cmd:'edit',action:()=>selected++}]});
 const entry = $('#map').contextmenu('getEntry', 'edit');
 assert.equal(entry.length, 1);
 assert.equal(typeof entry.data('actionHandler'), 'function');
 entry.data('actionHandler')();
 assert.equal(selected, 1);
 $('#map').contextmenu('replaceMenu', [{title:'Replacement',cmd:'replacement'}]);
 assert.match($('#map').contextmenu('getMenu').text(), /Replacement/);
 $('#map').contextmenu('destroy');
 w.close();
 console.log('PASS: context menu creates, opens, updates and replaces nested menus without removed jQuery helpers');
})().catch(error => { console.error(error); process.exitCode = 1; });
