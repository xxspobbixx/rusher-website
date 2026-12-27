(function(){'use strict';
function fmt(s){if(!isFinite(s)||s<0)s=0;var m=Math.floor(s/60),x=Math.floor(s%60);return m+':'+(x<10?'0':'')+x;}
function peaksFromUrl(url){return fetch(url).then(function(r){return r.arrayBuffer();}).then(function(buf){var C=window.AudioContext||window.webkitAudioContext;if(!C)throw 0;var ctx=new C();return ctx.decodeAudioData(buf).then(function(audio){var data=audio.getChannelData(0),out=[],n=42,block=Math.max(1,Math.floor(data.length/n));for(var i=0;i<n;i++){var max=0;for(var j=0;j<block;j+=Math.max(1,Math.floor(block/80))){var v=Math.abs(data[i*block+j]||0);if(v>max)max=v;}out.push(Math.max(.12,Math.min(1,max)));}ctx.close();return out;});}).catch(function(){var out=[],seed=0;for(var i=0;i<url.length;i++)seed=(seed*31+url.charCodeAt(i))>>>0;for(var k=0;k<42;k++){seed=(seed*1664525+1013904223)>>>0;out.push(.2+(seed%75)/100);}return out;});}
function draw(canvas,peaks,progress){var dpr=window.devicePixelRatio||1,w=canvas.clientWidth||210,h=38;canvas.width=w*dpr;canvas.height=h*dpr;var c=canvas.getContext('2d');c.scale(dpr,dpr);c.clearRect(0,0,w,h);var bw=w/peaks.length;peaks.forEach(function(p,i){var bh=Math.max(4,p*(h-6));c.fillStyle=(i/peaks.length<=progress)?'#7c3aed':'rgba(120,130,160,.55)';var x=i*bw+1;c.beginPath();if(c.roundRect)c.roundRect(x,(h-bh)/2,Math.max(2,bw-2),bh,3);else c.rect(x,(h-bh)/2,Math.max(2,bw-2),bh);c.fill();});}
function enhance(root){(root||document).querySelectorAll('.chat-voice audio,.chatbar-voice audio').forEach(function(audio){if(audio.dataset.waveReady)return;audio.dataset.waveReady='1';audio.removeAttribute('controls');audio.style.display='none';
var wrap=document.createElement('span');wrap.className='voice-wave-player';wrap.innerHTML='<button type="button" class="voice-wave-play" aria-label="Sprachnachricht abspielen">▶</button><canvas class="voice-wave-canvas" aria-hidden="true"></canvas><span class="voice-wave-time">0:00</span>';audio.parentNode.insertBefore(wrap,audio);
var btn=wrap.querySelector('button'),canvas=wrap.querySelector('canvas'),time=wrap.querySelector('.voice-wave-time'),peaks=[];
peaksFromUrl(audio.currentSrc||audio.src).then(function(p){peaks=p;draw(canvas,peaks,0);});
function update(){var d=audio.duration||0;time.textContent=fmt(audio.currentTime)+(d?' / '+fmt(d):'');if(peaks.length)draw(canvas,peaks,d?audio.currentTime/d:0);btn.textContent=audio.paused?'▶':'⏸';}
btn.addEventListener('click',function(){document.querySelectorAll('audio').forEach(function(a){if(a!==audio)a.pause();});if(audio.paused)audio.play();else audio.pause();});
canvas.addEventListener('click',function(e){if(!audio.duration)return;var r=canvas.getBoundingClientRect();audio.currentTime=audio.duration*Math.max(0,Math.min(1,(e.clientX-r.left)/r.width));update();});
['loadedmetadata','timeupdate','play','pause','ended'].forEach(function(ev){audio.addEventListener(ev,update);});update();
});}
window.R2510VoiceWave={enhance:enhance};
document.addEventListener('DOMContentLoaded',function(){enhance(document);new MutationObserver(function(ms){ms.forEach(function(m){m.addedNodes.forEach(function(n){if(n.nodeType===1)enhance(n);});});}).observe(document.body,{childList:true,subtree:true});});
})();
