/* SPDX-License-Identifier: GPL-3.0-or-later */
// Run with: node tests/tablemap_test.cjs
const vm = require('node:vm');
const source = require('node:fs').readFileSync(require('node:path').join(__dirname, '../js/tabletransfer.js'), 'utf8');
(async function runTests() {
function check(value, message) { if (!value) throw new Error(message); }
function environment(options = {}) {
    const storage = options.storage || new Map(), requests = [], navigations = [], pendingSources = [], pendingPosts = [];
    class Element {
        constructor(id = '') {
            this.id = id; this.handlers = {}; this.children = []; this.textContent = id; this.hidden = false; this.classes = new Set();
            this.style = {priorities:{},setProperty(key,value,priority) {this[key]=value; this.priorities[key]=priority;}};
            this.classList = {contains: c => this.classes.has(c), add: c => this.classes.add(c)};
        }
        append(...children) { this.children.push(...children); }
        setAttribute(key,value) { this[key]=value; }
        addEventListener(name, callback) { (this.handlers[name] ||= []).push(callback); }
        closest(selector) { return selector === '.tablediv' && this.id.startsWith('tablename') ? this : null; }
    }
    const tables = [1,2,3].map(id=>new Element('tablename'+id));
    tables[0].classes.add('red'); tables[1].classes.add('red');
    const body = new Element();
    const document = {body,referrer:options.floorNavigation ? 'http://localhost/takepos/floors.php?floor=1':'http://localhost/takepos/index.php?place=1',readyState:'complete',handlers:{},createElement:()=>new Element(),querySelectorAll:()=>tables,addEventListener(name,fn){this.handlers[name]=fn;}};
    const messages = Object.fromEntries(['RestoMoveThisOrder','RestoMovePickOnMap','RestoTransferDestinationBusy','RestoTransferInvalid','RestoTransferFailed','Cancel','RestoMovingOrder','RestoMoveSelectedTable','RestoMoveOpenOrder','RestoMoveSelectedHelp','RestoMoveLoading','RestoMoveClose'].map(key=>[key,key]));
    const window = {
        restoTableTransfer:options.disabled ? null : {url:'/custom/01resto/tabletransfer.php',posUrl:'/takepos/index.php',terminal:'1',doubleClickOpen:options.doubleClick !== false,token:'csrf-test',messages},
        location:{pathname:'/takepos/floors.php',href:'http://localhost/takepos/floors.php',search:options.edit?'?mode=edit':'?floor=1'},
        parent:{place:1,document:{getElementById:()=>({value:'999'})},location:{assign:url=>navigations.push(url)}},
        sessionStorage:{getItem:key=>storage.get(key),setItem:(key,value)=>storage.set(key,value),removeItem:key=>storage.delete(key)},
        confirm:()=>{throw new Error('Confirmation dialogs must never be used');}
    };
    const fetch = async (url, request = {}) => {
        requests.push({url,request});
        if(!request.method) {
            const id=Number(new URL(url,'http://localhost').searchParams.get('source'));
            const result=options.sourceFailure ? {ok:false,json:async()=>({success:false,error:'Order unavailable'})} : {ok:true,json:async()=>({success:true,order:{source:id,invoiceid:id*10,label:'Table '+id}})};
            if(options.deferSource) return await new Promise(resolve=>pendingSources.push(()=>resolve(result)));
            return result;
        }
        const result=options.conflict ? {ok:false,json:async()=>({success:false,code:'RestoTransferDestinationBusy',error:'Occupied on server'})} : {ok:true,json:async()=>({success:true,url:'/takepos/index.php?place=3'})};
        if(options.deferPost) return await new Promise(resolve=>pendingPosts.push(()=>resolve(result)));
        return result;
    };
    new vm.Script(source).runInNewContext({window,document,URL,URLSearchParams,MutationObserver:class{observe(){}},fetch});
    const panel=body.children[0];
    const controls=panel ? {open:panel.children[2].children[0],move:panel.children[2].children[1],cancel:panel.children[2].children[2],close:panel.children[3]}:{};
    function button(name){controls[name].handlers.click[0]();}
    async function click(table) {
        const event={target:table,prevented:false,preventDefault(){this.prevented=true;},stopImmediatePropagation(){}};
        if(document.handlers.click) await document.handlers.click(event);
        return event;
    }
    function doubleClick(table){if(document.handlers.dblclick) document.handlers.dblclick({target:table,preventDefault(){},stopImmediatePropagation(){}});}
    function escape(){document.handlers.keydown({key:'Escape',preventDefault(){},stopImmediatePropagation(){}});}
    return {storage,requests,navigations,pendingSources,pendingPosts,tables,body,panel,controls,button,click,doubleClick,escape,posts:()=>requests.filter(r=>r.request.method==='POST')};
}
let test=environment();
check(test.panel.hidden && test.panel.style.display==='none' && test.panel.style.priorities.display==='important','Initial panel must stay hidden even under native Dolibarr button CSS');
check(Object.values(test.controls).every(c=>c.hidden),'No initial move/cancel/actions without selecting a table');
check(!(await test.click(test.tables[2])).prevented && !test.requests.length,'Initial free-table click must retain native opening');
await test.click(test.tables[0]);
check(!test.controls.open.hidden && !test.controls.move.hidden && test.controls.cancel.hidden,'Selection must show Open/Move but not Cancel');
check(test.panel.children[0].textContent.endsWith('Table 1'),'Selected label must come from server');
check(test.posts().length===0,'Selecting an occupied table is read-only');
test.button('move');
check(test.controls.open.hidden && test.controls.move.hidden && !test.controls.cancel.hidden,'Moving must show only Cancel');
await test.click(test.tables[1]); await test.click(test.tables[0]);
check(!test.posts().length,'Occupied/source clicks must not transfer');
await test.click(test.tables[2]);
const posted=new URLSearchParams(test.posts()[0].request.body);
check(posted.get('invoiceid')==='10' && posted.get('source')==='1' && posted.get('destination')==='3' && posted.get('token')==='csrf-test','Transfer must use selected order, not the parent POS order');
check(test.navigations[0]==='/takepos/index.php?place=3','Destination click must transfer immediately without confirmation');
console.log('PASS: empty initial state, explicit selection, contextual actions, direct transfer without confirmation');

test=environment(); await test.click(test.tables[1]); test.button('open');
check(test.navigations[0]==='/takepos/index.php?place=2','Open must navigate to selected occupied table');
test=environment(); await test.click(test.tables[0]); test.button('move'); test.button('cancel');
check(test.controls.cancel.hidden && !test.controls.move.hidden && !test.posts().length,'Cancel must return to source selection without mutation');
test.button('move'); test.escape(); check(test.controls.cancel.hidden,'Escape must cancel move'); test.escape(); check(test.panel.hidden,'Second Escape must clear selection');
await test.click(test.tables[0]); test.button('close'); check(test.panel.hidden,'Close must clear selection');
console.log('PASS: Open, Cancel, close and Escape have distinct effects');

test=environment(); await test.click(test.tables[0]); test.button('move');
const nextFloor=environment({storage:test.storage,floorNavigation:true});
check(!nextFloor.controls.cancel.hidden && nextFloor.controls.move.hidden,'Move must persist across floors');
const reopened=environment({storage:test.storage});
check(reopened.panel.hidden && !reopened.storage.size,'New popup must discard stale move selection');
console.log('PASS: floor navigation preserves move; reopening starts without selection');

test=environment({conflict:true}); await test.click(test.tables[0]); test.button('move'); await test.click(test.tables[2]);
check(!test.navigations.length && test.tables[2].classList.contains('red') && test.panel.children[1].textContent==='Occupied on server','Concurrent occupancy must stay in map with inline error');
test=environment({sourceFailure:true}); await test.click(test.tables[0]);
check(test.controls.move.hidden && !test.controls.open.hidden && !test.posts().length,'Unavailable order must not offer Move');
check(!environment({edit:true}).panel && !environment({disabled:true}).panel,'Editor and switch OFF must remain unchanged');
console.log('PASS: inline errors and unavailable orders, editor and disabled option');

test=environment({deferSource:true});
const first=test.click(test.tables[0]), second=test.click(test.tables[1]);
test.pendingSources[1](); await second; test.pendingSources[0](); await first;
check(test.panel.children[0].textContent.endsWith('Table 2'),'A late source response must not overwrite newer selection');
test=environment({deferPost:true}); await test.click(test.tables[0]); test.button('move');
const transfer=test.click(test.tables[2]); await test.click(test.tables[2]);
check(test.posts().length===1,'Double destination clicks must submit only once');
test.pendingPosts[0](); await transfer;
console.log('PASS: rapid source selection and double-click protection');

test=environment(); await test.click(test.tables[1]); await test.click(test.tables[1]);
check(test.requests.length===1,'Second click must not repeat source lookup');
test.doubleClick(test.tables[1]);
check(test.navigations[0]==='/takepos/index.php?place=2' && !test.posts().length,'Double-click must open clicked order without transfer');
test=environment({deferSource:true});
const pendingSelection=test.click(test.tables[0]);
test.doubleClick(test.tables[0]); test.pendingSources[0](); await pendingSelection;
check(test.navigations.length===1 && test.panel.hidden,'Double-click must work during loading and ignore late lookup');
test=environment({doubleClick:false}); await test.click(test.tables[0]); test.doubleClick(test.tables[0]);
check(!test.navigations.length && !test.panel.hidden,'Switch OFF must keep source selection');
test=environment(); await test.click(test.tables[0]); test.button('move'); test.doubleClick(test.tables[1]);
check(!test.navigations.length && !test.posts().length,'Double-click must not open another order during moving');
console.log('PASS: direct double-click, pending lookup, dedicated switch OFF and moving guard');
})();
