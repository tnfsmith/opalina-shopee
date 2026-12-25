# Dựng cảnh gói quà bằng card đồ họa qua Edge chạy ngầm, ảnh ra nằm ở ra/. Xem README.md của thư mục trang-tri.
# python dung.py "dung.html?w=2000&spp=640&giay=170&sang=.48&ten=qua" 260
import sys,os,threading,subprocess,time,json
from http.server import SimpleHTTPRequestHandler,ThreadingHTTPServer
from urllib.parse import urlparse
here=os.path.dirname(os.path.abspath(__file__)); os.chdir(os.path.dirname(here))
page=sys.argv[1]; limit=float(sys.argv[2]) if len(sys.argv)>2 else 90
done=threading.Event()
class H(SimpleHTTPRequestHandler):
    def log_message(self,*a): pass
    def end_headers(self):
        self.send_header('Cache-Control','no-store'); super().end_headers()
    def do_POST(self):
        n=int(self.headers['Content-Length']); b=self.rfile.read(n); p=urlparse(self.path).path[1:]
        self.send_response(200); self.send_header('Content-Length','2'); self.end_headers(); self.wfile.write(b'ok')
        if p=='log': print(b.decode('utf8')[:3000],flush=True)
        elif p=='done': done.set()
        else: open(os.path.join(here,'ra',os.path.basename(p)),'wb').write(b)
os.makedirs(os.path.join(here,'ra'),exist_ok=True)
s=ThreadingHTTPServer(('127.0.0.1',0),H); threading.Thread(target=s.serve_forever,daemon=True).start()
edge=r"C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe"
t=time.time(); PROF=os.path.join(here,'prof-'+str(os.getpid()))
p=subprocess.Popen([edge,'--headless=new','--use-angle=d3d11','--enable-gpu','--ignore-gpu-blocklist','--force_high_performance_gpu','--no-first-run','--disable-background-timer-throttling','--disable-renderer-backgrounding','--user-data-dir='+PROF,f'http://127.0.0.1:{s.server_port}/qua3d/{page}'],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
ok=done.wait(limit)
subprocess.run(['taskkill','/PID',str(p.pid),'/T','/F'],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
tag=os.path.basename(PROF)
subprocess.run(['powershell','-NoProfile','-Command',"Get-CimInstance Win32_Process -Filter \"Name='msedge.exe'\" | Where-Object { $_.CommandLine -like '*"+tag+"*' } | ForEach-Object { Stop-Process -Id $_.ProcessId -Force -ErrorAction SilentlyContinue }"],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
import shutil; time.sleep(.5); shutil.rmtree(PROF,ignore_errors=True)
print('xong' if ok else 'HET GIO',round(time.time()-t,1),'s')
