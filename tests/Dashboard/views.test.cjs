const {test}=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
const path=require('node:path');
const views={exports:{}};
vm.runInNewContext(fs.readFileSync(path.join(__dirname,'../../public/dashboard/views.js'),'utf8'),{module:views,AbortController});
const {createPageLoader}=views.exports;
const deferred=()=>{let resolve,reject;const promise=new Promise((yes,no)=>{resolve=yes;reject=no;});return {promise,resolve,reject};};
function setup(options={}){
 let time=0,visible=null,renders=0,spinners=0,isBusy=false;const errors=[];
 const loader=createPageLoader({render:data=>{renders++;return {data,node:{}};},show:view=>{visible=view;},loading:()=>{spinners++;visible=null;},busy:value=>{isBusy=value;},error:(error,retained)=>{errors.push({error,retained});if(!retained)visible=null;},now:()=>time,...options});
 return {loader,errors,advance:n=>time+=n,get visible(){return visible;},get renders(){return renders;},get spinners(){return spinners;},get busy(){return isBusy;}};
}
test('returning to a fresh page restores the same view with no fetch or render',async()=>{
 const h=setup();let calls=0;const get=async()=>{calls++;return [1];};
 await h.loader.load('customers',get);const first=h.visible;
 await h.loader.load('vehicles',async()=>[2]);const spinners=h.spinners;
 await h.loader.load('customers',get);
 assert.equal(h.visible,first);assert.equal(calls,1);assert.equal(h.renders,2);assert.equal(h.spinners,spinners);assert.equal(h.busy,false);
});
test('stale pages appear immediately while refreshing and unchanged data keeps its nodes',async()=>{
 const h=setup();await h.loader.load('customers',async()=>[1]);const first=h.visible;
 await h.loader.load('vehicles',async()=>[2]);h.advance(60001);const request=deferred();
 const refreshed=h.loader.load('customers',()=>request.promise);
 assert.equal(h.visible,first);assert.equal(h.busy,true);assert.equal(h.spinners,2);
 request.resolve([1]);await refreshed;assert.equal(h.visible,first);assert.equal(h.renders,2);assert.equal(h.busy,false);
});
test('manual refresh bypasses the freshness window without clearing the table',async()=>{
 const h=setup();await h.loader.load('customers',async()=>[1]);const first=h.visible;const request=deferred();
 const refreshed=h.loader.load('customers',()=>request.promise,{force:true});assert.equal(h.visible,first);
 request.resolve([2]);await refreshed;assert.deepEqual(h.visible.data,[2]);assert.equal(h.renders,2);assert.equal(h.spinners,1);
});
test('a failed background refresh keeps data, but a forbidden or deleted page drops it',async()=>{
 const h=setup();await h.loader.load('customers',async()=>[1]);const first=h.visible;
 await h.loader.load('customers',async()=>{throw Error('Offline');},{force:true});assert.equal(h.visible,first);assert.equal(h.errors[0].retained,true);
 for(const status of [403,404]){
  await h.loader.load('customers',async()=>[1],{force:true});
  await h.loader.load('customers',async()=>{throw Object.assign(Error('Denied'),{status});},{force:true});assert.equal(h.visible,null);assert.equal(h.errors.at(-1).retained,false);
 }
});
test('rapid navigation aborts obsolete requests and late responses cannot overwrite a page',async()=>{
 const h=setup(),old=deferred();let signal;
 const previous=h.loader.load('customers',s=>{signal=s;return old.promise;});
 await h.loader.load('vehicles',async()=>[2]);assert.equal(signal.aborted,true);
 old.resolve([1]);await previous;assert.deepEqual(h.visible.data,[2]);assert.equal(h.renders,1);assert.equal(h.errors.length,0);
});
test('repeated clicks on a loading page share one request',async()=>{
 const h=setup(),request=deferred();let calls=0;const get=()=>{calls++;return request.promise;};
 const first=h.loader.load('customers',get),second=h.loader.load('customers',get);
 assert.equal(first,second);request.resolve([1]);await first;assert.equal(calls,1);assert.equal(h.renders,1);
});
test('successful mutations invalidate every related view and in-flight old responses',async()=>{
 const h=setup(),old=deferred();let calls=0;
 await h.loader.load('customers',async()=>[1]);
 const pending=h.loader.load('invoices',()=>old.promise);h.loader.invalidate();old.resolve([2]);await pending;
 await h.loader.load('customers',async()=>{calls++;return [3];});assert.equal(calls,1);assert.deepEqual(h.visible.data,[3]);
 await h.loader.load('invoices',async()=>[4]);assert.deepEqual(h.visible.data,[4]);
});
test('logging out discards cached account data and cancels a pending response',async()=>{
 const h=setup(),old=deferred();await h.loader.load('customers',async()=>[1]);const pending=h.loader.load('vehicles',()=>old.promise);
 h.loader.clear();old.resolve([2]);await pending;let calls=0;
 await h.loader.load('customers',async()=>{calls++;return ['new account'];});assert.equal(calls,1);assert.deepEqual(h.visible.data,['new account']);
});
test('different branches, filters and pagination have independent cache entries',async()=>{
 const h=setup();const keys=['branch1/page1','branch2/page1','branch2/page2','branch2/page2?q=andi'];const snapshots=[];
 for(const key of keys){await h.loader.load(key,async()=>key);snapshots.push(h.visible);}
 for(let i=0;i<keys.length;i++){await h.loader.load(keys[i],async()=>{throw Error('Unexpected fetch');});assert.equal(h.visible,snapshots[i]);}
 assert.equal(h.renders,4);assert.equal(h.errors.length,0);
});
test('the cache is bounded and retains recently used pages',async()=>{
 const h=setup({maxEntries:2});await h.loader.load('a',async()=>1);await h.loader.load('b',async()=>2);await h.loader.load('a',async()=>1);const first=h.visible;
 await h.loader.load('c',async()=>3);await h.loader.load('a',async()=>99);assert.equal(h.visible,first);
 await h.loader.load('b',async()=>22);assert.equal(h.visible.data,22);assert.equal(h.renders,4);
});
