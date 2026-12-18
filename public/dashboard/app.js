'use strict';
(() => {
  const $ = s => document.querySelector(s);
  const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  const money = v => new Intl.NumberFormat('id-ID',{style:'currency',currency:'IDR',maximumFractionDigits:0}).format(Number(v ?? 0));
  const number = v => new Intl.NumberFormat('id-ID').format(Number(v ?? 0));
  const today = () => new Intl.DateTimeFormat('en-CA',{timeZone:'Asia/Jakarta',year:'numeric',month:'2-digit',day:'2-digit'}).format(new Date());
  const fmt = (v, time = false) => v ? new Intl.DateTimeFormat('id-ID',{dateStyle:'medium',...(time?{timeStyle:'short'}:{}),timeZone:'Asia/Jakarta'}).format(new Date(v.length===10?v+'T12:00:00+07:00':v)) : '—';
  const statusNames = {pending:'Menunggu konfirmasi',confirmed:'Terkonfirmasi',waiting:'Sudah datang',in_progress:'Dalam pengerjaan',completed:'Selesai',cancelled:'Dibatalkan',unpaid:'Belum lunas',paid:'Lunas',success:'Berhasil',active:'Aktif',inactive:'Nonaktif'};
  const badge = v => `<span class="badge ${esc(v)}">${esc(statusNames[v] ?? v)}</span>`;
  const active = r => badge((r.is_active ?? r.status) ? 'active' : 'inactive');
  const sub = (main, second) => `<strong>${esc(main)}</strong>${second?`<span class="subline">${esc(second)}</span>`:''}`;
  const button = (action, id, text) => `<button class="table-action" data-action="${action}" data-id="${esc(id)}">${esc(text)}</button>`;
  const paths = {overview:'M3 3h7v7H3z M14 3h7v7h-7z M3 14h7v7H3z M14 14h7v7h-7z',bookings:'M4 5h16v16H4z M8 2v6 M16 2v6 M4 11h16',customers:'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2 M9 3a4 4 0 1 0 0 8 4 4 0 0 0 0-8 M17 4a4 4 0 0 1 0 8 M22 21v-2a4 4 0 0 0-3-4',vehicles:'M5 17a3 3 0 1 0 0 .1 M19 17a3 3 0 1 0 0 .1 M5 17l5-10 5 10H5 M10 7h5 M15 4h3l1 13',invoices:'M5 3h14v18l-3-2-4 2-4-2-3 2z M8 7h8 M8 11h8 M8 15h5',mechanics:'M14 6a5 5 0 0 0-6 6L2 18l4 4 6-6a5 5 0 0 0 6-6l-4 3-3-3z',inventories:'M3 7l9-5 9 5v12l-9 4-9-4z M3 7l9 5 9-5 M12 12v11',branches:'M3 21h18 M5 21V4h14v17 M9 8h2 M14 8h2 M9 12h2 M14 12h2 M10 21v-5h4v5',services:'M4 6h16 M4 12h16 M4 18h16 M8 3v6 M16 9v6 M10 15v6',reports:'M4 3v18h17 M8 16v-5 M13 16V6 M18 16v-8',admins:'M12 2l9 4v6c0 5-9 10-9 10S3 17 3 12V6z M8 12l3 3 5-6',logs:'M5 3h14v18H5z M8 7h8 M8 11h8 M8 15h5'};
  const icon = key => `<svg viewBox="0 0 24 24" aria-hidden="true"><path d="${paths[key] ?? paths.services}" stroke-linecap="round" stroke-linejoin="round"/></svg>`;
  let token = sessionStorage.getItem('motocare-ops-token');
  let actor, prefix, section = 'overview', page = 1, rows = [], branches = [];
  const sectionStates = new Map();
  let activeView;
  let filters = {from:today(),to:today(),branch_id:'',q:'',status:''};
  const superAdmin = () => actor?.roles.includes('super-admin');
  function clearSession(){ pageLoader.clear();sectionStates.clear();activeView=null;rows=[];$('#content').replaceChildren();section='overview';page=1;filters={from:today(),to:today(),branch_id:'',q:'',status:''}; token=null;actor=null;sessionStorage.removeItem('motocare-ops-token');$('#workspace').hidden=true;$('#login-view').hidden=false;$('#boot-message').hidden=true;$('#modal').close(); }
  const request = window.MotoCareHttp.createClient({ getToken: () => token, onUnauthorized: clearSession });
  async function api(path, options={}) {
    const result=await request(path,options);
    if(options.method && options.method.toUpperCase()!=='GET')pageLoader.invalidate();
    return result;
  }
  const pageLoader = window.MotoCareViews.createPageLoader({
    render: data => renderView(data),
    capture: view => { view.scrollY=window.scrollY;view.scrolls=[...$('#content').querySelectorAll('.table-wrap')].map(el=>({left:el.scrollLeft,top:el.scrollTop})); },
    show: view => {
      const samePage=activeView?.key===view.key;
      const scroll=samePage?window.scrollY:view.scrollY,positions=samePage?activeView.scrolls:view.scrolls;
      $('#content').replaceChildren(...view.nodes);rows=view.rows;activeView=view;
      $('#content').querySelectorAll('.table-wrap').forEach((el,i)=>{el.scrollLeft=positions?.[i]?.left??0;el.scrollTop=positions?.[i]?.top??0;});
      window.scrollTo({top:scroll,behavior:'instant'});
    },
    loading: () => { activeView=null;rows=[];$('#content').innerHTML='<div class="loading">Memuat data dari backend…</div>';window.scrollTo({top:0,behavior:'instant'}); },
    busy: (value,retained) => { $('#content').setAttribute('aria-busy',String(value));$('#refresh').disabled=value;$('#sync-status').textContent=value?(retained?'Memperbarui data…':'Memuat data…'):''; },
    error: (err,retained) => {
      if(!retained){activeView=null;rows=[];$('#content').innerHTML='<div class="empty"><strong>Data belum dapat dimuat</strong><button class="secondary" data-action="reload">Coba lagi</button></div>';}
      message(retained?'Data terakhir tetap ditampilkan. '+err.message:err.message);
    },
  });
  const endpoint = resource => prefix+'/'+resource;
  async function all(path, query={}){const out=[];for(let p=1;;p++){const r=await api(path,{query:{...query,page:p,per_page:100}});if(Array.isArray(r))return r;out.push(...r.data);if(r.current_page>=r.last_page)return out;}}
  const branchName = id => branches.find(b=>Number(b.id)===Number(id))?.name ?? `Cabang #${id}`;
  const opts = (items, value, getLabel=r=>r.name) => items.map(r=>`<option value="${esc(r.id)}" ${String(r.id)===String(value)?'selected':''}>${esc(getLabel(r))}</option>`).join('');
  const selectField = (name,label,items,value,required=true,getLabel) => `<label>${esc(label)}<select name="${name}" ${required?'required':''}><option value="">Pilih ${esc(label.toLowerCase())}</option>${opts(items,value,getLabel)}</select></label>`;
  const inputField = (name,label,type='text',value='',extra='') => `<label>${esc(label)}<input name="${name}" type="${type}" value="${esc(value)}" ${extra}></label>`;
  function message(text, good=false){$('#feedback').innerHTML=text?`<div class="${good?'success-message':'error'}">${esc(text)}</div>`:'';}
  const definitions = {
    bookings:{title:'Booking servis',description:'Pantau jadwal dan proses servis pelanggan.',columns:['Booking','Kendaraan','Cabang & jadwal','Status','Mekanik','Aksi'],cells:r=>[sub(r.booking_code,r.vehicle?.user?.name),sub(r.vehicle?.plate_number,[r.vehicle?.series,r.vehicle?.model].filter(Boolean).join(' ')),sub(r.branch?.name,fmt(r.booking_slot?.slot_date?.slice(0,10))+' · '+r.booking_slot?.start_time?.slice(0,5)),(r.status==='in_progress'&&r.invoice?'<span class="badge unpaid">Menunggu pembayaran</span>':badge(r.status)),esc(r.mechanic?.name??'Belum ditugaskan'),button('booking',r.id,'Lihat detail')]},
    customers:{title:'Pelanggan',description:'Data pelanggan yang terhubung dengan operasional Anda.',columns:['Pelanggan','Email','Telepon','Status','Aksi'],cells:r=>[sub(r.name,'#'+r.id),esc(r.email),esc(r.phone),active(r),superAdmin()?button('customer',r.id,r.status?'Nonaktifkan':'Aktifkan'):'—']},
    vehicles:{title:'Kendaraan pelanggan',description:'Data kendaraan dan kilometer terakhir yang tercatat.',columns:['Kendaraan','Pemilik','Nomor polisi','Kilometer','Status'],cells:r=>[sub(r.series+' '+r.model,r.year+' · '+(r.color??'')),esc(r.user?.name),esc(r.plate_number),number(r.odometer)+' km',active(r)]},
    invoices:{title:'Invoice & pembayaran',description:'Periksa tagihan dan catat pembayaran yang diterima.',columns:['Invoice','Booking','Cabang','Total','Status','Aksi'],cells:r=>[sub(r.invoice_number,fmt(r.issued_at)),esc(r.booking?.booking_code),esc(r.booking?.branch?.name),money(r.grand_total),badge(r.status),button('invoice',r.id,'Lihat invoice')]},
    mechanics:{title:'Tim mekanik',description:'Kelola mekanik dan ketersediaan tim di cabang.',create:'Tambah mekanik',columns:['Mekanik','Kode pegawai','Cabang','Spesialisasi','Status','Aksi'],cells:r=>[sub(r.name,r.phone),esc(r.employee_code),esc(branchName(r.branch_id)),esc(r.specialization??'—'),active(r),button('edit',r.id,'Edit')+button('archive',r.id,'Arsipkan')]},
    'booking-slots':{title:'Slot booking',description:'Atur kapasitas dan jadwal yang dapat dipilih di aplikasi mobile.',create:'Tambah slot',columns:['Tanggal','Cabang','Jam','Kapasitas','Status','Aksi'],cells:r=>[esc(fmt(r.slot_date?.slice(0,10))),esc(branchName(r.branch_id)),esc(r.start_time.slice(0,5)+' – '+r.end_time.slice(0,5)),`${r.current_capacity} / ${r.max_capacity}`,active(r),button('edit',r.id,'Edit')+button('archive',r.id,'Arsipkan')]},
    branches:{title:'Cabang MotoCare',description:'Kelola jaringan cabang dan jam operasional.',create:'Tambah cabang',columns:['Cabang','Kota','Jam operasional','Telepon','Status','Aksi'],cells:r=>[sub(r.name,r.code),esc(r.city),esc(r.opening_time.slice(0,5)+' – '+r.closing_time.slice(0,5)),esc(r.phone),active(r),button('edit',r.id,'Edit')+button('archive',r.id,'Arsipkan')]},
    'service-categories':{title:'Kategori layanan',description:'Susun kategori katalog layanan MotoCare.',create:'Tambah kategori',columns:['Kategori','Kode','Deskripsi','Status','Aksi'],cells:r=>[esc(r.name),esc(r.code),esc(r.description??'—'),active(r),button('edit',r.id,'Edit')+button('archive',r.id,'Arsipkan')]},
    services:{title:'Katalog layanan',description:'Kelola layanan global, estimasi durasi, dan harga dasar.',create:'Tambah layanan',columns:['Layanan','Kode','Durasi','Harga dasar','Status','Aksi'],cells:r=>[sub(r.name,r.description),esc(r.code),r.estimated_duration+' menit',money(r.base_price),active(r),button('edit',r.id,'Edit')+button('archive',r.id,'Arsipkan')]},
    'branch-services':{title:'Layanan per cabang',description:'Aktifkan layanan dan atur harga yang ditampilkan di mobile.',create:'Atur layanan cabang',columns:['Layanan','Harga cabang','Durasi','Status','Aksi'],cells:r=>[esc(r.service?.name),money(r.price),r.duration_min+' menit',active(r),button('branch-service',r.id,'Atur')]},
    spareparts:{title:'Master sparepart',description:'Kelola daftar suku cadang yang digunakan seluruh cabang.',create:'Tambah sparepart',columns:['Sparepart','Kode','Status','Aksi'],cells:r=>[esc(r.name),esc(r.code),active(r),button('edit',r.id,'Edit')]},
    inventories:{title:'Persediaan cabang',description:'Pantau stok, batas minimum, dan harga jual sparepart.',create:'Atur persediaan',columns:['Sparepart','Cabang','Stok','Minimum','Harga jual','Aksi'],cells:r=>[sub(r.sparepart?.name,r.sparepart?.code),esc(r.branch?.name),Number(r.stock)<=Number(r.min_stock)?`<span class="badge unpaid">${number(r.stock)} · Stok rendah</span>`:number(r.stock),number(r.min_stock),money(r.selling_price),button('adjust',r.id,'Sesuaikan stok')+button('inventory-config',r.id,'Atur harga')]},
    'inventory-transactions':{title:'Mutasi stok',description:'Riwayat perubahan stok persediaan cabang.',columns:['Waktu','ID persediaan','Perubahan','Alasan','Booking'],cells:r=>[esc(fmt(r.created_at,true)),esc('#'+r.inventory_id),esc((r.quantity_delta>0?'+':'')+r.quantity_delta),esc(r.reason),esc(r.booking_id?'#'+r.booking_id:'—')]},
    admins:{title:'Admin cabang',description:'Buat akun petugas dan tentukan cabang yang dikelola.',create:'Tambah admin',columns:['Admin','Email','Telepon','Cabang','Status','Aksi'],cells:r=>[esc(r.name),esc(r.email),esc(r.phone),esc(r.managed_branch?.name),active(r),button('edit',r.id,'Edit')]},
    'activity-logs':{title:'Log aktivitas',description:'Jejak aktivitas operasional dan perubahan data.',columns:['Waktu','Pengguna','Modul','Aksi','Deskripsi'],cells:r=>[esc(fmt(r.created_at,true)),esc('#'+r.user_id),esc(r.module),esc(r.action),esc(r.description)]},
  };
  function navigation(){
    const common=[['overview','Ringkasan','overview'],['bookings','Booking servis','bookings'],['invoices','Invoice & pembayaran','invoices'],['customers','Pelanggan','customers'],['vehicles','Kendaraan','vehicles'],['mechanics','Tim mekanik','mechanics'],['booking-slots','Slot booking','bookings'],['branch-services','Layanan cabang','services'],['inventories','Persediaan','inventories'],['inventory-transactions','Mutasi stok','inventories']];
    const management=superAdmin()?[['branches','Cabang','branches'],['services','Katalog layanan','services'],['service-categories','Kategori layanan','services'],['spareparts','Master sparepart','inventories'],['admins','Admin cabang','admins']]:[];
    $('#navigation').innerHTML=common.map(([s,t,i])=>`<button data-section="${s}">${icon(i)}${t}</button>`).join('')+(management.length?'<span class="nav-group">MANAJEMEN GLOBAL</span>':'')+management.map(([s,t,i])=>`<button data-section="${s}">${icon(i)}${t}</button>`).join('')+'<span class="nav-group">ANALITIK</span><button data-section="reports">'+icon('reports')+'Laporan</button><button data-section="activity-logs">'+icon('logs')+'Log aktivitas</button>';
  }
  async function enter(){
    actor=await api('/auth/me',{query:{include_branches:1}});
    if(!actor.roles.some(r=>['branch-admin','super-admin'].includes(r))) {
      await api('/auth/logout',{method:'POST'});clearSession();throw Error('Workspace ini untuk admin. Pelanggan menggunakan aplikasi MotoCare.');
    }
    prefix=superAdmin()?'/super-admin':'/admin';
    history.replaceState(null,'',prefix+location.hash);
    branches=superAdmin()?(actor.branches??[]):[actor.managed_branch].filter(Boolean);
    filters.branch_id=superAdmin()?'':String(actor.managed_branch_id);
    $('#login-view').hidden=true;$('#workspace').hidden=false;$('#boot-message').hidden=true;
    $('#user-name').textContent=actor.name;$('#role-label').textContent=superAdmin()?'Superadmin':'Admin cabang';
    $('#scope-label').textContent=superAdmin()?'Seluruh cabang':actor.managed_branch?.name;
    navigation();navigate(location.hash.slice(1)||'overview');
  }
  function navigate(next){
    if(!['overview','reports',...Object.keys(definitions)].includes(next)||(!superAdmin()&&['branches','services','service-categories','spareparts','admins'].includes(next)))next='overview';
    sectionStates.set(section,{page,filters:{...filters},drafts:Object.fromEntries([...$('#filters').querySelectorAll('input,select')].map(el=>[el.name,el.value]))});
    section=next;
    const saved=sectionStates.get(next);
    page=saved?.page??1;filters=saved?{...saved.filters}:{from:filters.from,to:filters.to,branch_id:superAdmin()?'':String(actor.managed_branch_id),q:'',status:''};
    location.hash=next;document.body.classList.remove('menu-open');
    document.querySelectorAll('[data-section]').forEach(b=>b.classList.toggle('active',b.dataset.section===section));
    const def=definitions[section];$('#breadcrumb-title').textContent=def?.title??(section==='reports'?'Laporan':'Ringkasan');$('#page-title').textContent=def?.title??(section==='reports'?'Laporan operasional':'Ringkasan operasional');$('#page-description').textContent=def?.description??'Lihat aktivitas bengkel dan perkembangan operasional Anda.';$('#page-eyebrow').textContent=section==='overview'?'WORKSHOP AT A GLANCE':section==='reports'?'INSIGHTS & REPORTS':'WORKSHOP MANAGEMENT';
    drawFilters();if(saved?.drafts)$('#filters').querySelectorAll('input,select').forEach(el=>{if(el.name in saved.drafts&&!(section==='branch-services'&&el.name==='branch_id'))el.value=saved.drafts[el.name];});load();
  }
  function drawFilters(){
    const serviceBranches=branches.filter(b=>b.status);
    if(section==='branch-services'){
      if(!serviceBranches.some(b=>String(b.id)===filters.branch_id))filters.branch_id=String(serviceBranches[0]?.id??'');
      if(!serviceBranches.length){$('#filters').innerHTML='';return;}
    }
    let out='';
    if(['overview','reports'].includes(section))out+=inputField('from','Dari tanggal','date',filters.from,'required')+inputField('to','Sampai tanggal','date',filters.to,'required');
    if((superAdmin()&&['overview','reports','bookings','mechanics','booking-slots','inventories'].includes(section))||section==='branch-services')out+=`<label>Cabang<select name="branch_id">${section==='branch-services'?'':'<option value="">Seluruh cabang</option>'}${opts(section==='branch-services'?serviceBranches:branches,filters.branch_id)}</select></label>`;
    if(section==='bookings')out+=`<label>Status<select name="status"><option value="">Semua status</option>${['pending','confirmed','waiting','in_progress','completed','cancelled'].map(s=>`<option value="${s}" ${filters.status===s?'selected':''}>${statusNames[s]}</option>`).join('')}</select></label>`;
    if(section==='customers')out+=inputField('q','Cari pelanggan','search',filters.q,'placeholder="Nama pelanggan"');
    if(out&&section!=='branch-services')out+='<button class="secondary" data-action="filter">Terapkan</button>';
    if(definitions[section]?.create)out+=`<button class="primary" data-action="create">+ &nbsp;${esc(definitions[section].create)}</button>`;
    $('#filters').innerHTML=out;
    if(section==='branch-services'&&!filters.branch_id){filters.branch_id=String(branches[0]?.id??'');const select=$('#filters [name=branch_id]');if(select)select.value=filters.branch_id;}
  }
  function table(def,data,title,total){return `<section class="panel"><div class="panel-head"><h3>${esc(title??def.title)}</h3><small>${number(total??data.length)} data</small></div><div class="table-wrap"><table><thead><tr>${def.columns.map(c=>`<th scope="col">${esc(c)}</th>`).join('')}</tr></thead><tbody>${data.map(r=>`<tr>${def.cells(r).map(c=>`<td>${c}</td>`).join('')}</tr>`).join('')}</tbody></table>${data.length?'':'<div class="empty"><strong>Belum ada data</strong>Data akan muncul setelah ada aktivitas atau ditambahkan oleh tim.</div>'}</div></section>`;}
  function pagination(r){return `<div class="pagination"><span class="total">${number(r.total)} data</span><button data-action="prev" ${r.current_page<=1?'disabled':''}>Sebelumnya</button><span>Halaman ${r.current_page} / ${r.last_page}</span><button data-action="next" ${r.current_page>=r.last_page?'disabled':''}>Berikutnya</button></div>`;}
  function viewRequest(){
    if(['overview','reports'].includes(section))return {path:endpoint('dashboard'),query:{from:filters.from,to:filters.to,branch_id:filters.branch_id,include_recent:1}};
    const query={page,per_page:15};
    if(['bookings','mechanics','booking-slots','inventories'].includes(section))query.branch_id=filters.branch_id;
    if(section==='customers')query.q=filters.q;
    if(section==='bookings')query.status=filters.status;
    return {path:endpoint(section==='branch-services'?`branches/${filters.branch_id}/services`:section),query};
  }
  function viewKey(request){return JSON.stringify([actor.id,prefix,section,request.path,request.query]);}
  function renderView(data){
    let html,viewRows=[];
    if(data===null){html='<div class="empty"><strong>Belum ada cabang aktif</strong>'+(superAdmin()?'Tambahkan atau aktifkan cabang sebelum mengatur layanan.<div class="action-row"><button class="primary" data-section="branches">Kelola cabang</button></div>':'Hubungi superadmin untuk mengaktifkan cabang Anda.')+'</div>';}
    else if(['overview','reports'].includes(section)){
      const stats=data;viewRows=stats.recent_bookings;
        const counts=stats.status_counts, bars=['pending','confirmed','waiting','in_progress','completed','cancelled'].map(s=>`<div class="bar-row"><span>${esc(statusNames[s])}</span><div class="bar-track"><div class="bar-fill" style="width:${stats.total_bookings?Number(counts[s]??0)/stats.total_bookings*100:0}%"></div></div><b>${number(counts[s]??0)}</b></div>`).join('');
        html=`<div class="stat-grid"><div class="stat-card"><div class="stat-name">Total booking <span class="stat-mark">▦</span></div><div class="stat-value">${number(stats.total_bookings)}</div><small>Dalam periode terpilih</small></div><div class="stat-card accent"><div class="stat-name">Pendapatan diterima <span class="stat-mark">Rp</span></div><div class="stat-value">${money(stats.revenue)}</div><small>Pembayaran berhasil dalam periode</small></div><div class="stat-card"><div class="stat-name">Pelanggan <span class="stat-mark">♧</span></div><div class="stat-value">${number(stats.total_customers)}</div><small>Total pelanggan dalam cakupan akses</small></div><div class="stat-card"><div class="stat-name">Mekanik aktif <span class="stat-mark">⚒</span></div><div class="stat-value">${number(stats.mechanics)}</div><small>Tim dalam cakupan cabang</small></div></div><div class="overview-grid"><section class="panel"><div class="panel-head"><h3>Status booking</h3><small>${esc(fmt(stats.from))} – ${esc(fmt(stats.to))}</small></div><div class="panel-body">${bars}</div></section>${section==='reports'?`<section class="panel"><div class="panel-head"><h3>Booking per cabang</h3></div><div class="panel-body">${stats.bookings_by_branch.length?stats.bookings_by_branch.map(b=>`<div class="bar-row"><span>${esc(branchName(b.branch_id))}</span><div class="bar-track"><div class="bar-fill" style="width:${stats.total_bookings?b.total/stats.total_bookings*100:0}%"></div></div><b>${number(b.total)}</b></div>`).join(''):'<p class="muted">Belum ada booking dalam periode ini.</p>'}</div></section>`:`<section class="scope-card"><div><span class="eyebrow">OPERASIONAL TERHUBUNG</span><h2>${esc(superAdmin()?'Satu jaringan. Satu workspace.':actor.managed_branch?.name)}</h2><p>Booking dari aplikasi pelanggan tersedia di sini. Perbarui status agar pelanggan mengetahui progres servisnya.</p></div><button class="secondary" data-action="goto-bookings">Kelola booking</button></section>`}</div>${table(definitions.bookings,viewRows,'Booking terbaru dalam periode',stats.total_bookings)}`;
    }else{viewRows=data.data;html=table(definitions[section],viewRows,undefined,data.total)+pagination(data);}
    const container=document.createElement('div');container.innerHTML=html;
    return {key:viewKey(viewRequest()),nodes:[...container.childNodes],rows:viewRows,scrollY:0};
  }
  function load(options={}){
    message('');
    const request=viewRequest(),key=viewKey(request);
    const missingBranch=section==='branch-services'&&!filters.branch_id;
    return pageLoader.load(key,signal=>missingBranch?Promise.resolve(null):api(request.path,{query:request.query,signal}),options);
  }
  function modal(title,body){$('#modal-title').textContent=title;$('#modal-body').innerHTML=body;if(!$('#modal').open)$('#modal').showModal();}
  function form(title,fields,save,label='Simpan perubahan'){
    modal(title,`<form id="editor"><div id="form-error" role="alert"></div><div class="form-grid">${fields}</div><div class="form-actions"><button type="button" class="secondary" data-action="close">Batal</button><button class="primary" type="submit">${esc(label)}</button></div></form>`);
    $('#editor').addEventListener('submit',async e=>{e.preventDefault();const f=e.target,buttons=f.querySelectorAll('button');buttons.forEach(b=>b.disabled=true);$('#form-error').textContent='';try{const data=Object.fromEntries(new FormData(f));f.querySelectorAll('input[type=checkbox]').forEach(c=>data[c.name]=c.checked);await save(data);$('#modal').close();const refreshed=await load({force:true});if(refreshed)message('Perubahan berhasil disimpan.',true);}catch(err){const box=$('#form-error');if(box){box.className='error';box.textContent=err.message;box.scrollIntoView({block:'nearest'});}}finally{buttons.forEach(b=>b.disabled=false);}});
  }
  async function editor(r={}){
    const resource=section, editing=!!r.id, fields=[];
    const field=(name,label,type='text',extra='required')=>fields.push(inputField(name,label,type,['opening_time','closing_time','start_time','end_time'].includes(name)?r[name]?.slice(0,5):name==='slot_date'?r[name]?.slice(0,10):r[name]??'',extra));
    const check=(name,label)=>fields.push(`<label class="checkbox"><input type="checkbox" name="${name}" ${r[name]!==false?'checked':''}>${label}</label>`);
    const branch=()=>fields.push(selectField('branch_id','Cabang',branches,filters.branch_id));
    if(resource==='branches'){
      field('code','Kode cabang','text','required maxlength="20" placeholder="Contoh: DPK01"');field('name','Nama cabang','text','required maxlength="255"');field('city','Kota');field('province','Provinsi');field('address','Alamat');field('phone','Telepon','tel','');field('email','Email','email','');fields.push(inputField('opening_time','Jam buka','time',r.opening_time?.slice(0,5)??'08:00','required'),inputField('closing_time','Jam tutup','time',r.closing_time?.slice(0,5)??'17:00','required'));field('latitude','Latitude','number','step="any" min="-90" max="90"');field('longitude','Longitude','number','step="any" min="-180" max="180"');check('status','Cabang aktif');
    }else if(resource==='mechanics'){
      if(superAdmin()&&!editing)branch();field('employee_code','Kode pegawai');field('name','Nama mekanik');field('phone','Telepon','tel','');field('specialization','Spesialisasi','text','');check('is_active','Mekanik aktif');
    }else if(resource==='booking-slots'){
      if(superAdmin()&&!editing)branch();field('slot_date','Tanggal','date',`required min="${today()}"`);field('start_time','Jam mulai','time');field('end_time','Jam selesai','time');field('max_capacity','Kapasitas','number','required min="1" max="100"');check('is_active','Slot aktif');
    }else if(resource==='service-categories'){
      field('code','Kode kategori');field('name','Nama kategori');field('description','Deskripsi','text','');check('is_active','Kategori aktif');
    }else if(resource==='services'){
      const categories=await all(endpoint('service-categories'));fields.push(selectField('service_category_id','Kategori',categories.filter(c=>c.is_active),r.service_category_id));field('code','Kode layanan');field('name','Nama layanan');field('description','Deskripsi','text','');field('base_price','Harga dasar (Rp)','number','required min="0" max="99999999" step="0.01"');field('estimated_duration','Durasi (menit)','number','required min="1" max="1440"');check('is_active','Layanan aktif');
    }else if(resource==='spareparts'){
      field('code','Kode sparepart');field('name','Nama sparepart');if(editing)check('is_active','Sparepart aktif');
    }else if(resource==='admins'){
      field('name','Nama admin');fields.push(selectField('managed_branch_id','Cabang',branches.filter(b=>b.status),r.managed_branch_id));
      if(!editing){field('email','Email','email');field('phone','Nomor telepon','tel');field('password','Password','password','required minlength="10" maxlength="72" autocomplete="new-password"');field('password_confirmation','Konfirmasi password','password','required minlength="10" maxlength="72" autocomplete="new-password"');}else check('status','Akun aktif');
    }
    form((editing?'Edit ':'Tambah ')+({branches:'cabang',mechanics:'mekanik','booking-slots':'slot booking','service-categories':'kategori',services:'layanan',spareparts:'sparepart',admins:'admin'}[resource]??''),fields.join(''),async data=>{
      Object.keys(data).forEach(k=>{if(data[k]===''&&['email','phone','latitude','longitude'].includes(k))data[k]=null;});
      if(resource==='admins'&&!editing&&data.password!==data.password_confirmation)throw Error('Konfirmasi password tidak sama.');
      const saved=await api(endpoint(resource)+(editing?'/'+r.id:''),{method:editing?'PATCH':'POST',body:data});
      if(resource==='branches'){branches=branches.filter(b=>b.id!==saved.id);branches.push({id:saved.id,name:saved.name,status:saved.status});branches.sort((a,b)=>a.name.localeCompare(b.name,'id'));drawFilters();}
    },editing?'Simpan perubahan':'Tambah data');
  }
  async function configureBranchService(r){
    const b=r?.branch_id??filters.branch_id;
    if(!b)throw Error('Tambahkan atau aktifkan cabang melalui menu Cabang terlebih dahulu.');
    const services=await all('/services');
    if(!services.length)throw Error('Belum ada layanan aktif. Tambahkan kategori dan layanan melalui menu Katalog layanan terlebih dahulu.');
    form('Atur layanan · '+branchName(b),selectField('service_id','Layanan',services,r?.service_id)+inputField('price','Harga cabang (Rp)','number',r?.price??'','required min="0" max="99999999" step="0.01"')+inputField('duration_min','Durasi (menit)','number',r?.duration_min??'','required min="1" max="1440"')+`<label class="checkbox"><input name="is_active" type="checkbox" ${r?.is_active!==false?'checked':''}>Tersedia untuk booking</label>`,async data=>{const {service_id,...body}=data;await api(endpoint(`branches/${b}/services/${service_id}`),{method:'PUT',body});});
  }
  async function inventoryConfig(r){
    const parts=await all(endpoint('spareparts'));
    form('Atur persediaan cabang',selectField('branch_id','Cabang',branches,r?.branch_id??filters.branch_id)+selectField('sparepart_id','Sparepart',parts.filter(p=>p.is_active),r?.sparepart_id)+inputField('min_stock','Stok minimum','number',r?.min_stock??0,'required min="0" max="1000000"')+inputField('selling_price','Harga jual (Rp)','number',r?.selling_price??'','required min="0" max="99999999" step="0.01"'),async data=>{const {branch_id,sparepart_id,...body}=data;await api(endpoint(`branches/${branch_id}/inventory/${sparepart_id}`),{method:'PUT',body});});
  }
  async function bookingDetail(id){
    const b=await api(endpoint('bookings/'+id));const v=b.vehicle??{};
    const transitions={pending:[['confirmed','Konfirmasi booking'],['cancelled','Batalkan']],confirmed:[['waiting','Tandai sudah datang'],['cancelled','Batalkan']],waiting:[['in_progress','Mulai servis'],['cancelled','Batalkan']]};
    const actions=(transitions[b.status]??[]).map(([s,t])=>`<button class="${s==='cancelled'?'danger-button':'primary'}" data-booking-status="${s}">${t}</button>`).join('')+(['confirmed','waiting'].includes(b.status)?'<button class="secondary" id="assign-mechanic">Tugaskan mekanik</button>':'')+(['pending','confirmed'].includes(b.status)?'<button class="secondary" id="reschedule">Ubah jadwal</button>':'')+(b.status==='in_progress'&&!b.service_record?'<button class="primary" id="finish-service">Selesaikan servis & buat invoice</button>':'')+(b.invoice?`<button class="secondary" id="open-invoice">Lihat invoice</button>`:'');
    modal(b.booking_code,`<div id="detail-feedback" role="alert"></div><div class="detail-grid"><div><dt>Status</dt><dd>${badge(b.status)}${b.invoice&&b.status==='in_progress'?' '+badge('unpaid'):''}</dd></div><div><dt>Cabang</dt><dd>${esc(b.branch?.name)}</dd></div><div><dt>Kendaraan</dt><dd>${sub(v.plate_number,v.series+' '+v.model+' · '+number(v.odometer)+' km')}</dd></div><div><dt>Jadwal</dt><dd>${esc(fmt(b.booking_slot?.slot_date?.slice(0,10)))} · ${esc(b.booking_slot?.start_time?.slice(0,5))}</dd></div><div><dt>Mekanik</dt><dd>${esc(b.mechanic?.name??'Belum ditugaskan')}</dd></div><div><dt>Catatan pelanggan</dt><dd>${esc(b.notes??'—')}</dd></div></div><h3>Layanan dipesan</h3><div class="table-wrap"><table><tbody>${b.booking_services.map(s=>`<tr><td>${esc(s.service_name)}</td><td>${s.qty} × ${money(s.price)}</td><td class="right">${money(s.subtotal)}</td></tr>`).join('')}</tbody></table></div><div class="action-row">${actions}</div>${b.service_record?`<div class="mini-note"><strong>Hasil servis</strong><br>${esc(b.service_record.diagnosis)}<br>${esc(b.service_record.work_notes??'')}</div>`:''}<h3 class="detail-section">Riwayat aktivitas</h3><ol class="timeline">${b.histories.map(h=>`<li>${esc(h.description)}<small>${esc(fmt(h.created_at,true))} · ${esc(statusNames[h.status])}</small></li>`).join('')}</ol>`);
    document.querySelectorAll('[data-booking-status]').forEach(btn=>btn.addEventListener('click',()=>{
      const status=btn.dataset.bookingStatus;
      form(status==='cancelled'?'Batalkan booking':'Perbarui status booking',`<div class="wide mini-note">${esc(b.booking_code)} akan diubah menjadi ${esc(statusNames[status])}.</div>`+inputField('reason','Catatan','text','','maxlength="500"'),async body=>{await api(endpoint(`bookings/${id}/status`),{method:'PATCH',body:{...body,status}});});
    }));
    $('#assign-mechanic')?.addEventListener('click',async()=>{try{const mechanics=await all(endpoint('mechanics'),{branch_id:b.branch_id});form('Tugaskan mekanik',selectField('mechanic_id','Mekanik',mechanics.filter(m=>m.is_active),b.mechanic_id),async body=>{await api(endpoint(`bookings/${id}/assign-mechanic`),{method:'POST',body});});}catch(e){detailError(e);}});
    $('#reschedule')?.addEventListener('click',()=>reschedule(b));
    $('#finish-service')?.addEventListener('click',()=>finish(b).catch(detailError));
    $('#open-invoice')?.addEventListener('click',()=>invoiceDetail(b.invoice.id).catch(detailError));
  }
  function detailError(e){const box=$('#detail-feedback');if(box){box.className='error';box.textContent=e.message;}else message(e.message);}
  function reschedule(b){
    form('Ubah jadwal booking',inputField('date','Tanggal baru','date',b.booking_slot.slot_date.slice(0,10),`required min="${today()}"`)+`<label>Slot baru<select name="booking_slot_id" required><option value="">Pilih tanggal untuk memuat slot</option></select></label><div class="mini-note wide">Penugasan mekanik akan dihapus setelah jadwal berubah.</div>`,async data=>{await api(endpoint(`bookings/${b.id}/reschedule`),{method:'POST',body:{booking_slot_id:data.booking_slot_id}});});
    const loadSlots=async()=>{const date=$('#editor [name=date]').value;try{const slots=await api(`/branches/${b.branch_id}/availability`,{query:{date}});const select=$('#editor [name=booking_slot_id]');if(select)select.innerHTML='<option value="">Pilih slot tersedia</option>'+opts(slots,undefined,s=>s.start_time.slice(0,5)+' – '+s.end_time.slice(0,5)+' ('+s.remaining_capacity+' tersisa)');}catch(e){$('#form-error').className='error';$('#form-error').textContent=e.message;}};
    $('#editor [name=date]').addEventListener('change',loadSlots);loadSlots();
  }
  async function finish(b){
    const inventory=await all(endpoint('inventories'),{branch_id:b.branch_id});
    const fields=inputField('before_odometer','Kilometer sebelum servis','number',b.vehicle.odometer,`required min="${b.vehicle.odometer}" max="2000000000"`)+inputField('after_odometer','Kilometer sesudah servis','number',b.vehicle.odometer,`required min="${b.vehicle.odometer}" max="2000000000"`)+`<label class="wide">Diagnosis<textarea name="diagnosis" maxlength="4000" required></textarea></label><label class="wide">Catatan pengerjaan<textarea name="work_notes" maxlength="4000"></textarea></label><div class="wide"><h3>Sparepart yang digunakan</h3><p class="subline">Opsional. Stok berkurang dan harga ditambahkan ke invoice.</p><div id="parts" class="parts-list"></div><button type="button" id="add-part" class="secondary" style="margin-top:12px">Tambah sparepart</button></div><div class="wide"><h3>Penyesuaian jasa</h3><div class="parts-list">${b.booking_services.map(s=>`<label>${esc(s.service_name)} — diskon total (Rp)<input name="discount_${s.id}" type="number" value="${esc(s.discount??0)}" min="0" max="${esc(s.subtotal)}" step="0.01"></label>`).join('')}</div></div>`;
    form('Selesaikan servis · '+b.booking_code,fields,async data=>{
      const parts=[...document.querySelectorAll('.part-row')].map(row=>({inventory_id:row.querySelector('select').value,qty:Number(row.querySelector('input').value)}));
      if(parts.some(p=>!p.inventory_id))throw Error('Pilih sparepart pada setiap baris.');
      if(new Set(parts.map(p=>p.inventory_id)).size!==parts.length)throw Error('Sparepart yang sama cukup satu baris.');
      await api(endpoint(`bookings/${b.id}/finish-service`),{method:'POST',body:{before_odometer:data.before_odometer,after_odometer:data.after_odometer,diagnosis:data.diagnosis,work_notes:data.work_notes,parts,service_adjustments:b.booking_services.map(s=>({booking_service_id:s.id,discount:data['discount_'+s.id]}))}});
    },'Selesaikan & buat invoice');
    $('#add-part').addEventListener('click',()=>{const row=document.createElement('div');row.className='part-row';row.innerHTML=`<select aria-label="Sparepart" required><option value="">Pilih sparepart</option>${opts(inventory.filter(i=>i.stock>0),undefined,i=>i.sparepart.name+' · stok '+i.stock+' · '+money(i.selling_price))}</select><input aria-label="Jumlah sparepart" type="number" min="1" max="100" value="1" required><button type="button" class="icon-button" aria-label="Hapus sparepart">×</button>`;row.querySelector('button').onclick=()=>row.remove();$('#parts').append(row);});
  }
  async function invoiceDetail(id){
    const i=await api(endpoint('invoices/'+id)),payments=i.payments??[],paid=payments.filter(p=>p.status==='success').reduce((sum,p)=>sum+Number(p.amount),0),balance=Math.max(0,Number(i.grand_total)-paid);
    modal(i.invoice_number,`<div id="detail-feedback" role="alert"></div><div class="detail-grid"><div><dt>Status</dt><dd>${badge(i.status)}</dd></div><div><dt>Diterbitkan</dt><dd>${esc(fmt(i.issued_at,true))}</dd></div><div><dt>Booking</dt><dd>${esc(i.booking?.booking_code)}</dd></div><div><dt>Cabang</dt><dd>${esc(i.booking?.branch?.name)}</dd></div></div><div class="table-wrap"><table><thead><tr><th>Rincian</th><th>Jumlah</th><th>Harga satuan</th><th>Subtotal</th></tr></thead><tbody>${i.items.map(it=>`<tr><td>${esc(it.description)}</td><td>${it.qty}</td><td>${money(it.unit_price)}</td><td>${money(it.subtotal)}</td></tr>`).join('')}<tr><td colspan="3">Subtotal</td><td>${money(i.subtotal)}</td></tr><tr><td colspan="3">Diskon</td><td>${money(i.discount)}</td></tr><tr><td colspan="3">Pajak</td><td>${money(i.tax)}</td></tr><tr><td colspan="3"><strong>Total tagihan</strong></td><td><strong>${money(i.grand_total)}</strong></td></tr><tr><td colspan="3">Sudah dibayar</td><td>${money(paid)}</td></tr><tr><td colspan="3"><strong>Sisa pembayaran</strong></td><td><strong>${money(balance)}</strong></td></tr></tbody></table></div>${i.status==='unpaid'?'<div class="action-row"><button class="primary" id="record-payment">Catat pembayaran</button></div>':''}<h3 class="detail-section">Riwayat pembayaran</h3>${payments.length?payments.map(p=>`<div class="mini-note">${esc(fmt(p.paid_at,true))} · ${esc(p.payment_method.toUpperCase())} · ${money(p.amount)}<br>Referensi: ${esc(p.reference_number)}</div>`).join(''):'<p class="muted">Belum ada pembayaran tercatat.</p>'}`);
    $('#record-payment')?.addEventListener('click',()=>{
      form('Catat pembayaran',`<div class="wide mini-note">Catat hanya pembayaran yang sudah diterima. Sisa tagihan: ${money(balance)}. Booking selesai setelah tagihan lunas.</div><label>Metode<select name="payment_method" required><option value="cash">Tunai</option><option value="transfer">Transfer bank</option><option value="qris">QRIS</option><option value="card">Kartu</option></select></label>`+inputField('amount','Jumlah diterima (Rp)','number',balance,`required min="0.01" max="${balance}" step="0.01"`)+inputField('reference_number','Nomor referensi / bukti','text','','required maxlength="150"'),async body=>{await api(endpoint(`invoices/${id}/payments`),{method:'POST',body});},'Simpan pembayaran');
    });
  }
  async function action(name,id){
    const r=rows.find(r=>String(r.id)===String(id));
    if(name==='reload')return load({force:true});if(name==='goto-bookings')return navigate('bookings');if(name==='next'){page++;return load();}if(name==='prev'){page=Math.max(1,page-1);return load();}if(name==='close')return $('#modal').close();
    if(name==='filter'){ $('#filters').querySelectorAll('input,select').forEach(el=>filters[el.name]=el.value);page=1;return load({force:true}); }
    if(name==='create'){if(section==='branch-services')return configureBranchService();if(section==='inventories')return inventoryConfig();return editor();}
    if(name==='booking')return bookingDetail(id);if(name==='invoice')return invoiceDetail(id);if(name==='edit')return editor(r);if(name==='branch-service')return configureBranchService(r);if(name==='inventory-config')return inventoryConfig(r);
    if(name==='archive')return form('Arsipkan data',`<p class="wide">Arsipkan ${esc(r.name??r.slot_date?.slice(0,10)??r.id)}? Data dengan aktivitas berjalan dilindungi oleh backend.</p>`,async()=>{await api(endpoint(`${section}/${id}`),{method:'DELETE'});if(section==='branches'){branches=branches.filter(b=>String(b.id)!==String(id));drawFilters();}},'Arsipkan');
    if(name==='adjust')return form('Sesuaikan stok · '+r.sparepart?.name,`<div class="wide mini-note">Stok sekarang: ${number(r.stock)}. Gunakan angka positif untuk penambahan, negatif untuk pengurangan.</div>`+inputField('quantity_delta','Perubahan stok','number','','required min="-1000000" max="1000000" step="1"')+inputField('reason','Alasan perubahan','text','','required maxlength="255"'),async body=>{if(!Number(body.quantity_delta))throw Error('Perubahan stok tidak boleh nol.');await api(endpoint(`inventories/${id}/adjust`),{method:'POST',body});});
    if(name==='customer')return form(r.status?'Nonaktifkan pelanggan':'Aktifkan pelanggan',`<p class="wide">${esc(r.status?'Nonaktifkan':'Aktifkan')} akun ${esc(r.name)}?</p>`,async()=>{await api(endpoint(`customers/${id}`),{method:'PATCH',body:{status:!r.status}});},'Simpan status');
  }
  $('#login-form').addEventListener('submit',async e=>{e.preventDefault();const button=e.target.querySelector('button');button.disabled=true;$('#login-error').textContent='';try{const body=Object.fromEntries(new FormData(e.target));const result=await api('/auth/login',{method:'POST',body:{...body,device_name:'MotoCare Operations'},auth:false});token=result.token;sessionStorage.setItem('motocare-ops-token',token);await enter();e.target.reset();}catch(err){$('#login-error').textContent=err.message;}finally{button.disabled=false;}});
  $('#logout').addEventListener('click',async()=>{const b=$('#logout');b.disabled=true;try{await api('/auth/logout',{method:'POST'});clearSession();}catch(e){message(e.message);}finally{b.disabled=false;}});
  $('#filters').addEventListener('change',e=>{if(section==='branch-services'&&e.target.name==='branch_id'){filters.branch_id=e.target.value;page=1;load();}});
  $('#refresh').addEventListener('click',()=>load({force:true}));$('#modal-close').addEventListener('click',()=>$('#modal').close());$('#menu-toggle').addEventListener('click',()=>document.body.classList.toggle('menu-open'));
  document.addEventListener('click',e=>{const nav=e.target.closest('[data-section]');if(nav){navigate(nav.dataset.section);return;}const target=e.target.closest('[data-action]');if(target){action(target.dataset.action,target.dataset.id).catch(e=>message(e.message));}});
  window.addEventListener('hashchange',()=>{const next=location.hash.slice(1);if(next!==section)navigate(next);});
  if(token)enter().catch(e=>{if(actor){$('#boot-message').hidden=true;$('#login-view').hidden=false;}else clearSession();$('#login-error').textContent=e.message;});else clearSession();
})();
