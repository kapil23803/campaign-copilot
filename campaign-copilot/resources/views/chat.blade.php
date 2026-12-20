<!doctype html>
<html><head><meta charset="utf-8"><meta name="csrf-token" content="{{ csrf_token() }}">
<title>Campaign Copilot - {{ $brand->name }}</title>
<style>
*{box-sizing:border-box}body{font:15px system-ui;margin:0;display:flex;height:100vh;background:#f4f5f7}
main{flex:1;display:flex;flex-direction:column;min-width:0}aside{width:340px;background:#fff;border-left:1px solid #ddd;overflow:auto;padding:14px}
header{padding:12px 18px;background:#fff;border-bottom:1px solid #ddd;display:flex;justify-content:space-between;align-items:center}
#log{flex:1;overflow:auto;padding:18px}.m{max-width:75%;padding:9px 13px;border-radius:12px;margin:8px 0;white-space:pre-wrap}
.user{background:#2b59ff;color:#fff;margin-left:auto}.assistant{background:#fff;border:1px solid #e0e0e0}
form{display:flex;gap:8px;padding:12px;background:#fff;border-top:1px solid #ddd}input{flex:1;padding:10px}button{padding:9px 14px;cursor:pointer}
.c{border:1px solid #ddd;border-radius:8px;padding:10px;margin-bottom:10px;font-size:13px}.b{font-size:11px;padding:2px 7px;border-radius:9px;background:#eee}
.draft{background:#fff3cd}.approved{background:#cfe2ff}.sent{background:#d1e7dd}.c button{margin-top:6px;background:#198754;color:#fff;border:0;border-radius:5px}
</style></head><body>
<main>
 <header><b>{{ $brand->name }} · Campaign Copilot</b>
  <form method="post" action="/logout" style="padding:0;border:0">@csrf<button>Log out</button></form></header>
 <div id="log">
  @foreach($history as $m)<div class="m {{ $m->role }}">{{ $m->content }}</div>@endforeach
 </div>
 <form id="f"><input id="t" autocomplete="off" placeholder="e.g. Invite everyone who attended last week's webinar but hasn't left a review." required><button>Send</button></form>
</main>
<aside><b>Campaigns</b><div id="cs"></div></aside>
<script>
const tok=document.querySelector('meta[name=csrf-token]').content, log=document.getElementById('log');
const H={'Content-Type':'application/json','X-CSRF-TOKEN':tok,'Accept':'application/json'};
function add(role,text){const d=document.createElement('div');d.className='m '+role;d.textContent=text;log.appendChild(d);log.scrollTop=log.scrollHeight}
async function campaigns(){
 const list=await (await fetch('/campaigns',{headers:H})).json(), box=document.getElementById('cs'); box.innerHTML='';
 for(const c of list){const d=document.createElement('div');d.className='c';
  const t=document.createElement('div');t.innerHTML='<b></b> <span class="b '+c.status+'"></span>';
  t.querySelector('b').textContent='#'+c.id+' '+c.name;t.querySelector('span').textContent=c.status;d.appendChild(t);
  const s=document.createElement('div');s.textContent='Subject: '+c.subject;d.appendChild(s);
  const m=document.createElement('div');m.style.color='#555';m.textContent=c.message;d.appendChild(m);
  const n=document.createElement('div');n.textContent=c.recipients+' recipients · '+c.delivered+' delivered';d.appendChild(n);
  if(c.status==='draft'){const b=document.createElement('button');b.textContent='Approve & send';
   b.onclick=async()=>{b.disabled=true;await fetch('/campaigns/'+c.id+'/approve',{method:'POST',headers:H});add('assistant','Campaign #'+c.id+' approved and queued.');setTimeout(campaigns,1500)};d.appendChild(b)}
  box.appendChild(d)}
}
document.getElementById('f').onsubmit=async e=>{e.preventDefault();const t=document.getElementById('t'),v=t.value;t.value='';add('user',v);
 const r=await fetch('/chat',{method:'POST',headers:H,body:JSON.stringify({message:v})});const j=await r.json();add('assistant',j.reply||j.message||'Error');campaigns()};
log.scrollTop=log.scrollHeight;campaigns();
</script></body></html>
