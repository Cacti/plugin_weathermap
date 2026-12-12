// Hover notes and captions with non-ASCII text must render as written.
// The server base64-encodes the UTF-8 bytes of the hover HTML (WeatherMap::MakeHTML).
const {JSDOM}=require('jsdom'), jquery=require('jquery'), fs=require('node:fs'), path=require('node:path'), assert=require('node:assert/strict');
(async()=>{
 const html='<div>Zürich – 東京 ✓</div>';
 const dom=new JSDOM('<map name="test"><area shape="rect" coords="0,0,100,100"></map>',{url:'https://cacti.example/cacti/plugins/weathermap/view.php',runScripts:'outside-only',pretendToBeVisual:true});
 const w=dom.window,$=jquery(w);w.$=w.jQuery=$;
 w.eval(fs.readFileSync(path.join(process.env.CACTI_JS_DIR,'jquery-ui.js'),'utf8'));
 $('area').attr('data-hover',Buffer.from(html,'utf8').toString('base64'));
 w.eval(fs.readFileSync(path.join(__dirname,'../../js/weathermap.js'),'utf8'));
 await new Promise(r=>$(r));await new Promise(r=>setImmediate(r));
 assert.equal(w.wmDecodeHover(Buffer.from(html,'utf8').toString('base64')),html,'UTF-8 hover HTML decodes intact');
 assert.equal(w.wmDecodeHover(Buffer.from('<b>plain</b>').toString('base64')),'<b>plain</b>','ASCII hover HTML is unchanged');
 assert.equal(w.wmDecodeHover(undefined),'','A missing attribute decodes to empty text');
 $('area')[0].dispatchEvent(new w.MouseEvent('mouseover',{bubbles:true}));
 assert.match($('.ui-tooltip').text(),/Zürich – 東京 ✓/,'The popup shows the note as written');
 // Browsers without TextDecoder use the decodeURIComponent(escape()) path.
 const decoder=w.TextDecoder;delete w.TextDecoder;
 assert.equal(w.wmDecodeHover(Buffer.from(html,'utf8').toString('base64')),html,'The fallback decoder keeps UTF-8 text intact');
 assert.equal(w.wmDecodeHover(Buffer.from([0x61,0xff]).toString('base64')),'a\u00ff','The fallback decoder shows invalid UTF-8 as raw text');
 w.TextDecoder=decoder;
 console.log('HoverUtf8Test PASS');
 w.close();
})().catch(e=>{console.error(e);process.exit(1);});
