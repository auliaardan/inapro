import json,numpy as np,wave
from scipy.signal import butter,sosfilt,fftconvolve
sr=48000;J=json.load(open('cues.json'));N=int(J['end']*sr);out=np.zeros((N+sr*2,2));rng=np.random.default_rng(5)
def bp(x,lo,hi,o=2):return sosfilt(butter(o,[lo,hi],'band',fs=sr,output='sos'),x)
def lp(x,f,o=2):return sosfilt(butter(o,f,'low',fs=sr,output='sos'),x)
n=lambda d:rng.standard_normal(int(d*sr))
T=lambda d:np.arange(int(d*sr))/sr
def env(d,a,k):t=T(d);return np.minimum(t/a,1)*np.exp(-np.maximum(t-a,0)*k)
def sweep(d,f0,f1,pk=.45,q=.5):
    # noise with a moving band: crossfade of fixed bands
    x=n(d);t=T(d)/d;fs=np.geomspace(150,9000,14);c=np.where(t<pk,np.interp(t,[0,pk],[np.log(f0),np.log(f1)]),np.interp(t,[pk,1],[np.log(f1),np.log(f0*1.3)]));y=np.zeros_like(x)
    for f in fs:y+=bp(x,f*.8,min(f*1.25,20000),1)*np.exp(-((c-np.log(f))/q)**2)
    e=np.where(t<pk,(t/pk)**2,np.exp(-(t-pk)*5)*(1-np.clip((t-.85)/.15,0,1)));return y*e
def tone(f0,f1,d,a,k,g=1):t=T(d);f=f1+(f0-f1)*np.exp(-t*45);return g*np.sin(2*np.pi*np.cumsum(f)/sr)*env(d,a,k)
def pad(*xs):
    m=max(map(len,xs));return sum(np.pad(x,(0,m-len(x))) for x in xs)
def at(x,d):return np.concatenate([np.zeros(int(d*sr)),x])
def mk(k):
    v=rng.uniform(.93,1.07)
    if k=='whoosh':return sweep(.75,220,1900)
    if k=='burst':return pad(sweep(1.1,160,2600,.4),tone(95,45,.6,.02,8,2.2))
    if k=='swish':return sweep(.42,700,4200)
    if k=='wipe':return sweep(1.15,900,5000,.5,.4)
    if k=='puff':return bp(n(.22),500*v,2400*v)*env(.22,.05,24)
    if k=='snap':return pad(bp(n(.05),1800*v,5200*v)*env(.05,.0008,120),tone(1500*v,820*v,.05,.0008,95,.35))
    if k=='key':return pad(bp(n(.07),1400*v,4800)*env(.07,.0008,85),tone(330*v,170,.07,.001,60,.5))
    if k=='click':return pad(bp(n(.03),2200,6500)*env(.03,.0005,190),at(bp(n(.03),1500,4500)*env(.03,.0005,200)*.7,.065),tone(420,240,.05,.001,80,.35))
    if k=='tick':return pad(bp(n(.03),2500,7000)*env(.03,.0005,210)*.7,tone(1150*v,900*v,.05,.0008,90,.5))
    if k=='tickhi':return pad(bp(n(.05),900,3500)*env(.05,.0008,110),tone(620,400,.12,.001,38,1))
    if k=='pop':return tone(260*v,620*v,.13,.003,34,1.2)
    if k=='paper':
        x=bp(n(.38),1100,7500)*env(.38,.004,15)*(1+.8*np.repeat(rng.uniform(-1,1,95),192)[:int(.38*sr)]);return pad(.8*x,tone(150,75,.3,.003,20,1.5),lp(n(.2),500)*env(.2,.002,30)*2)
    if k=='alert':
        kn=lambda:pad(tone(330,210,.22,.0015,20,1.5),bp(n(.08),700,2600)*env(.08,.001,55));return pad(kn(),at(kn(),.17))
    if k=='error':
        b=lambda:lp(np.sign(np.sin(2*np.pi*135*T(.12))),900)*env(.12,.004,14);return pad(b(),at(b(),.15))
    if k=='flip':return pad(sweep(.2,900,3800,.4)*.7,at(pad(bp(n(.05),1200,4500)*env(.05,.0008,90),tone(420*v,230,.07,.001,50,.6)),.1))
    if k=='thunk':return pad(tone(170,58,.5,.002,11,1.8),bp(n(.09),500,3000)*env(.09,.001,50)*.8)
    if k=='draw':
        d=1.9;t=T(d);return bp(n(d),2500,6500)*np.sin(np.pi*t/d)**.7*(.6+.4*np.sin(2*np.pi*11*t))
LV=dict(whoosh=.30,burst=.5,swish=.24,wipe=.26,puff=.13,snap=.24,key=.32,click=.34,tick=.24,tickhi=.34,pop=.34,paper=.46,alert=.55,error=.28,flip=.34,thunk=.6,draw=.05)
for c in J['cues']:
    x=mk(c['n']);x=x/np.abs(x).max()*LV[c['n']]*c['g'];i=max(0,int(c['t']*sr));a=(np.clip(c['p'],-1,1)*.7+1)*np.pi/4
    m=min(len(x),len(out)-i);out[i:i+m,0]+=x[:m]*np.cos(a)*1.3;out[i:i+m,1]+=x[:m]*np.sin(a)*1.3
# short room
L=int(.4*sr);ir=np.stack([lp(rng.standard_normal(L),5000)*np.exp(-np.arange(L)/sr*16) for _ in'ab'],1);ir/=np.sqrt((ir**2).sum(0))
wet=np.stack([fftconvolve(out[:,k],ir[:,k])[:len(out)] for k in(0,1)],1)
# near-silent room tone so the gaps are not dead digital silence
air=np.stack([lp(rng.standard_normal(len(out)),700) for _ in'ab'],1)*.0022
y=out+wet*.16;y=y/np.abs(y).max();y=np.tanh(y*1.9)/np.tanh(1.9)*.84;y=(y+air)[:N];f=int(.4*sr);y[-f:]*=np.linspace(1,0,f)[:,None]
w=wave.open('sfx.wav','wb');w.setnchannels(2);w.setsampwidth(2);w.setframerate(sr);w.writeframes((y*32767).astype('<i2').tobytes());print('peak',abs(y).max(),'cues',len(J['cues']))
