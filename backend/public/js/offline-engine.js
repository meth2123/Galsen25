(() => {
const KEY='galsen_local_games';
const LAYOUT=['BBBBB','BBBBB','BB.WW','WWWWW','WWWWW'];
const DIRS=[[1,0],[-1,0],[0,1],[0,-1]];
const opp=c=>c==='black'?'white':'black';
const fwd=c=>c==='black'?1:-1;
const promoRow=c=>c==='black'?4:0;
const inb=(r,c)=>r>=0&&r<5&&c>=0&&c<5;
const clone=o=>JSON.parse(JSON.stringify(o));
const uid=()=>'L'+Date.now().toString(36)+Math.random().toString(36).slice(2,7);
const COLORS=['black','white'];

function create(){
  const n={B:0,W:0};
  const board=LAYOUT.map(l=>[...l].map(ch=>{
    if(ch==='.')return null; n[ch]++;
    return {id:ch+n[ch],color:ch==='B'?'black':'white',type:'normal'};
  }));
  return {id:uid(),board,current_player:'black',status:'active',active_piece_id:null,surplace:null,result:null,version:0,updated:Date.now()};
}
function find(s,id){for(let r=0;r<5;r++)for(let c=0;c<5;c++)if(s.board[r][c]&&s.board[r][c].id===id)return {row:r,col:c};return null;}
function count(s,color){return s.board.flat().filter(p=>p&&p.color===color).length;}

function simple(s,r,c){
  const p=s.board[r][c]; if(!p)return []; const out=[];
  if(p.type==='king'){
    for(const [dr,dc] of DIRS){let a=r+dr,b=c+dc;while(inb(a,b)&&!s.board[a][b]){out.push({row:a,col:b});a+=dr;b+=dc;}}
    return out;
  }
  for(const [a,b] of [[r+fwd(p.color),c],[r,c-1],[r,c+1]])if(inb(a,b)&&!s.board[a][b])out.push({row:a,col:b});
  return out;
}
function caps(s,r,c){
  const p=s.board[r][c]; if(!p)return []; const out=[];
  const rev=(s.active_piece_id===p.id&&s.last_dir)?[-s.last_dir[0],-s.last_dir[1]]:null;
  if(p.type==='king'){
    for(const [dr,dc] of DIRS){
      if(rev&&dr===rev[0]&&dc===rev[1])continue;
      let a=r+dr,b=c+dc;
      while(inb(a,b)&&!s.board[a][b]){a+=dr;b+=dc;}
      if(!inb(a,b))continue;
      const t=s.board[a][b]; if(t.color===p.color)continue;
      const over={row:a,col:b}; a+=dr;b+=dc;
      while(inb(a,b)&&!s.board[a][b]){out.push({from:{row:r,col:c},over,to:{row:a,col:b},captured:t.id});a+=dr;b+=dc;}
    }
    return out;
  }
  for(const [dr,dc] of [[fwd(p.color),0],[0,-1],[0,1]]){
    if(rev&&dr===rev[0]&&dc===rev[1])continue;
    const oa=r+dr,ob=c+dc,la=r+2*dr,lb=c+2*dc;
    if(!inb(oa,ob)||!inb(la,lb))continue;
    const t=s.board[oa][ob];
    if(!t||t.color===p.color||s.board[la][lb])continue;
    out.push({from:{row:r,col:c},over:{row:oa,col:ob},to:{row:la,col:lb},captured:t.id});
  }
  return out;
}
function capturing(s,color){
  const res={};
  for(let r=0;r<5;r++)for(let c=0;c<5;c++){const p=s.board[r][c];if(p&&p.color===color){const o=caps(s,r,c);if(o.length)res[p.id]=o;}}
  return res;
}
function lastPiece(s){
  for(const col of COLORS)if(count(s,col)===1)s.board.flat().forEach(p=>{if(p&&p.color===col)p.type='king';});
}
function promote(s,id){
  const pos=find(s,id),p=pos&&s.board[pos.row][pos.col];
  if(p&&p.type!=='king'&&pos.row===promoRow(p.color))p.type='king';
  lastPiece(s);
}
function result(s,next,elimOnly){
  for(const col of COLORS)if(count(s,col)===0)return {winner:opp(col),reason:'elimination'};
  if(elimOnly)return null;
  if(count(s,'black')===1&&count(s,'white')===1&&!(next&&Object.keys(capturing(s,next)).length))return {winner:null,reason:'draw_one_each'};
  return null;
}
function finish(s,res,ev){
  s.status='finished';s.active_piece_id=null;s.surplace=null;s.result=res;
  ev.push({type:'game_finished',winner:res.winner,reason:res.reason});
}
const done=(s,ev)=>{s.version++;s.updated=Date.now();return {state:s,events:ev};};

function legal(s){
  if(s.status==='finished')return [];
  const a=[];
  if(s.status==='surplace')(s.surplace.eligible||[]).forEach(id=>a.push({type:'claim',piece_id:id}));
  if(s.active_piece_id){
    const pos=find(s,s.active_piece_id);
    if(pos)caps(s,pos.row,pos.col).forEach(o=>a.push({type:'move',from:o.from,to:o.to,capture:true}));
    a.push({type:'end_chain'});return a;
  }
  const me=s.current_player,cp=capturing(s,me);
  Object.values(cp).flat().forEach(o=>a.push({type:'move',from:o.from,to:o.to,capture:true}));
  for(let r=0;r<5;r++)for(let c=0;c<5;c++){const p=s.board[r][c];
    if(p&&p.color===me)simple(s,r,c).forEach(t=>a.push({type:'move',from:{row:r,col:c},to:t,capture:false}));}
  return a;
}

function play(s0,from,to){
  if(s0.status==='finished')return {error:'La partie est terminée.'};
  const s=clone(s0),me=s.current_player,ev=[];
  if(s.status==='surplace'){s.status='active';s.surplace=null;ev.push({type:'surplace_window_expired'});}
  const p=s.board[from.row][from.col];
  if(!p||p.color!==me)return {error:'Aucune de vos pièces sur cette case.'};
  if(s.active_piece_id&&s.active_piece_id!==p.id)return {error:'Poursuivez la chaîne avec la pièce active.'};
  const cap=caps(s,from.row,from.col).find(o=>o.to.row===to.row&&o.to.col===to.col);
  if(cap){
    const was=p.type;
    s.board[cap.over.row][cap.over.col]=null;
    s.board[from.row][from.col]=null;
    s.board[to.row][to.col]=p;
    s.active_piece_id=p.id;
    s.last_dir=[Math.sign(to.row-from.row),Math.sign(to.col-from.col)];
    ev.push({type:'capture',piece_id:p.id,captured_piece_id:cap.captured,from:cap.from,to:cap.to});
    promote(s,p.id);
    if(was!=='king'&&p.type==='king')ev.push({type:'promotion',piece_id:p.id});
    if(caps(s,to.row,to.col).length)return done(s,ev);
    s.active_piece_id=null;
    const fin=result(s,opp(me));
    if(fin)finish(s,fin,ev);else s.current_player=opp(me);
    return done(s,ev);
  }
  if(s.active_piece_id)return {error:'Une chaîne de captures doit être poursuivie.'};
  if(!simple(s,from.row,from.col).some(t=>t.row===to.row&&t.col===to.col))return {error:'Déplacement illégal.'};
  const eligible=Object.keys(capturing(s,me)),viol=eligible.length>0,was=p.type;
  s.board[from.row][from.col]=null;s.board[to.row][to.col]=p;
  ev.push({type:'move',piece_id:p.id,from,to});
  promote(s,p.id);
  if(was!=='king'&&p.type==='king')ev.push({type:'promotion',piece_id:p.id});
  const fin=viol?result(s,null,true):result(s,opp(me));
  if(fin){finish(s,fin,ev);return done(s,ev);}
  s.current_player=opp(me);
  if(viol){s.status='surplace';s.surplace={eligible,offender:me};ev.push({type:'surplace_window_opened',eligible});}
  return done(s,ev);
}

function endChain(s0){
  if(s0.status==='finished'||!s0.active_piece_id)return {error:'Aucune chaîne en cours.'};
  const s=clone(s0),me=s.current_player,id=s.active_piece_id,pos=find(s,id);
  const forgotten=pos&&caps(s,pos.row,pos.col).length?id:null;
  s.active_piece_id=null;s.current_player=opp(me);
  const ev=[{type:'chain_stopped',forgotten_piece_id:forgotten}];
  if(forgotten){s.status='surplace';s.surplace={eligible:[forgotten],offender:me};ev.push({type:'surplace_window_opened',eligible:[forgotten]});}
  return done(s,ev);
}

function claim(s0,id){
  if(s0.status!=='surplace'||!(s0.surplace.eligible||[]).includes(id))return {error:'Réclamation impossible.'};
  const s=clone(s0),me=s.current_player,pos=find(s,id);
  if(!pos)return {error:'Pièce introuvable.'};
  s.board[pos.row][pos.col]=null;s.status='active';s.surplace=null;lastPiece(s);
  const ev=[{type:'surplace_claimed',piece_id:id,position:pos,claimed_by:me}];
  const fin=result(s,me);
  if(fin)finish(s,fin,ev);
  return done(s,ev);
}

function resign(s0,color){
  if(s0.status==='finished')return {error:'La partie est terminée.'};
  const s=clone(s0),ev=[];finish(s,{winner:opp(color),reason:'resignation'},ev);return done(s,ev);
}

function list(){try{return JSON.parse(localStorage.getItem(KEY)||'[]');}catch{return [];}}
function put(a){try{localStorage.setItem(KEY,JSON.stringify(a));}catch{}}
function save(s){
  const a=list().filter(x=>x.id!==s.id);
  if(s.status!=='finished')a.unshift(s);
  put(a.slice(0,20));
}
const remove=id=>put(list().filter(x=>x.id!==id));
const get=id=>list().find(x=>x.id===id)||null;

window.Offline={create,legal,play,endChain,claim,resign,list,save,remove,get};
})();
