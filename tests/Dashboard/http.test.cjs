const {test}=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
const path=require('node:path');
const transport={exports:{}};
vm.runInNewContext(fs.readFileSync(path.join(__dirname,'../../public/dashboard/http.js'),'utf8'),{module:transport,TypeError,SyntaxError,Error,DOMException,Response,AbortController,URLSearchParams,setTimeout,clearTimeout,fetch});
const {createClient}=transport.exports;
const json=(data,status=200)=>new Response(JSON.stringify({success:status<400,data}),{status});
const pendingFetch=(_url,{signal})=>new Promise((resolve,reject)=>signal.addEventListener('abort',()=>reject(new DOMException('Aborted','AbortError')),{once:true}));

test('unwraps response and sends bearer token and query',async()=>{
 let request;const api=createClient({getToken:()=> 'staff-token',fetchImpl:async(url,opts)=>{request={url,opts};return json({data:[{id:1}]});}});
 const result=await api('/customers',{query:{page:2,q:'Budi',empty:''}});assert.equal(result.data[0].id,1);assert.equal(request.opts.headers.Authorization,'Bearer staff-token');assert.match(request.url,/page=2/);assert.doesNotMatch(request.url,/empty=/);
});
test('leaving a page aborts its pending request without reporting a network failure',async()=>{
 const navigation=new AbortController();const api=createClient({fetchImpl:pendingFetch});const result=api('/customers',{signal:navigation.signal});navigation.abort();await assert.rejects(result,e=>e.name==='AbortError'&&!e.message.includes('backend'));
});
test('already canceled loads never reach the server',async()=>{
 let calls=0;const navigation=new AbortController();navigation.abort();const api=createClient({fetchImpl:async()=>{calls++;return json([]);}});await assert.rejects(api('/customers',{signal:navigation.signal}),e=>e.name==='AbortError');assert.equal(calls,0);
});
test('a slow server is distinguished from a broken network',async()=>{
 const api=createClient({fetchImpl:pendingFetch,timeoutMs:5});await assert.rejects(api('/dashboard'),e=>e.message.startsWith('Server belum merespons'));
 const offline=createClient({fetchImpl:async()=>{throw new TypeError('Failed to fetch');}});await assert.rejects(offline('/customers'),e=>e.message.startsWith('Tidak dapat menghubungi backend'));
});
test('validation is preserved and payments are never automatically retried',async()=>{
 let calls=0;const api=createClient({fetchImpl:async()=>{calls++;return new Response(JSON.stringify({success:false,errors:{amount:['Amount exceeds balance.']}}),{status:422});}});await assert.rejects(api('/invoices/1/payments',{method:'POST',body:{amount:99}}),/Amount exceeds balance/);assert.equal(calls,1);
});
test('a rejected old token cannot sign out a newer session',async()=>{
 let token='old',expired=0;const api=createClient({getToken:()=>token,onUnauthorized:()=>expired++,fetchImpl:async()=>{token='new';return json(null,401);}});await assert.rejects(api('/auth/me'),/Sesi berakhir/);assert.equal(expired,0);
});
test('the current rejected token does sign out',async()=>{
 let expired=0;const api=createClient({getToken:()=> 'current',onUnauthorized:()=>expired++,fetchImpl:async()=>json(null,401)});await assert.rejects(api('/auth/me'),/Sesi berakhir/);assert.equal(expired,1);
});
test('completed requests release their navigation abort listener',async()=>{
 let inner;const navigation=new AbortController();const api=createClient({fetchImpl:async(_url,{signal})=>{inner=signal;return json([]);}});await api('/customers',{signal:navigation.signal});navigation.abort();assert.equal(inner.aborted,false);
});

test('HTTP failures preserve status so cached forbidden views can be removed',async()=>{
 const api=createClient({fetchImpl:async()=>json(null,403)});await assert.rejects(api('/customers'),e=>e.status===403);
});
