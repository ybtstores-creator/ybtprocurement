const { app, BrowserWindow, shell, dialog, Menu, ipcMain } = require('electron');
const { spawn } = require('child_process');
const path = require('path');
const fs = require('fs');
const net = require('net');
const http = require('http');

let phpProcess = null;
let mainWindow = null;

function findFreePort() {
  return new Promise((resolve, reject) => {
    const server = net.createServer();
    server.unref();
    server.on('error', reject);
    server.listen(0, '127.0.0.1', () => {
      const port = server.address().port;
      server.close(() => resolve(port));
    });
  });
}

function waitForServer(url, timeoutMs = 15000) {
  const start = Date.now();
  return new Promise((resolve, reject) => {
    function attempt() {
      const req = http.get(url, (res) => {
        res.resume();
        resolve();
      });
      req.on('error', () => {
        if (Date.now() - start > timeoutMs) {
          reject(new Error('Local PHP server did not start in time.'));
        } else {
          setTimeout(attempt, 200);
        }
      });
      req.setTimeout(1500, () => {
        req.destroy();
      });
    }
    attempt();
  });
}

function getRuntimePaths() {
  if (app.isPackaged) {
    return {
      phpBin: path.join(process.resourcesPath, 'php', 'php.exe'),
      phpDir: path.join(process.resourcesPath, 'php'),
      appDir: path.join(process.resourcesPath, 'app'),
      iconPath: path.join(process.resourcesPath, 'app', 'icon.ico'),
    };
  }
  const localPhp = path.join(__dirname, 'resources', 'php', 'php.exe');
  const systemPhp = 'C:\\Users\\HP\\php\\php.exe';
  return {
    phpBin: fs.existsSync(localPhp) ? localPhp : systemPhp,
    phpDir: fs.existsSync(localPhp) ? path.dirname(localPhp) : path.dirname(systemPhp),
    appDir: path.resolve(__dirname, '..', 'YBT-PROCUREMENT'),
    iconPath: path.join(__dirname, 'assets', 'icon.ico'),
  };
}

function stopPhpServer() {
  if (phpProcess && !phpProcess.killed) {
    try {
      phpProcess.kill('SIGTERM');
    } catch (_) {
      try { phpProcess.kill(); } catch (__) {}
    }
    phpProcess = null;
  }
}

async function startPhpServer() {
  const { phpBin, phpDir, appDir } = getRuntimePaths();
  if (!fs.existsSync(phpBin)) {
    throw new Error(`Bundled PHP runtime not found at: ${phpBin}`);
  }
  if (!fs.existsSync(appDir)) {
    throw new Error(`Application files not found at: ${appDir}`);
  }

  const port = await findFreePort();
  const dataDir = path.join(app.getPath('appData'), 'YBT Procurement');
  if (!fs.existsSync(dataDir)) {
    fs.mkdirSync(dataDir, { recursive: true });
  }

  const extDir = path.join(phpDir, 'ext');
  const routerPath = path.join(appDir, 'router.php');
  const args = [
    '-n',
    '-d', `extension_dir=${extDir}`,
    '-d', 'extension=pdo_sqlite',
    '-d', 'extension=sqlite3',
    '-d', 'extension=mbstring',
    '-d', 'extension=fileinfo',
    '-d', 'extension=openssl',
    '-d', 'upload_max_filesize=20M',
    '-d', 'post_max_size=24M',
    '-d', 'display_errors=0',
    '-S', `127.0.0.1:${port}`,
    '-t', appDir,
    routerPath,
  ];

  phpProcess = spawn(phpBin, args, {
    cwd: appDir,
    env: {
      ...process.env,
      YBT_DATA_DIR: dataDir,
    },
    windowsHide: true,
    stdio: 'ignore',
  });

  phpProcess.on('exit', () => {
    phpProcess = null;
  });

  const baseUrl = `http://127.0.0.1:${port}`;
  await waitForServer(`${baseUrl}/login.php`, 15000);
  return baseUrl;
}

function createWindow(baseUrl) {
  Menu.setApplicationMenu(null);

  mainWindow = new BrowserWindow({
    width: 1320,
    height: 840,
    minWidth: 980,
    minHeight: 660,
    title: 'YBT Procurement',
    icon: path.join(__dirname, 'assets', 'icon.ico'),
    backgroundColor: '#F4F6F5',
    show: false,
    webPreferences: {
      preload: path.join(__dirname, 'preload.js'),
      contextIsolation: true,
      nodeIntegration: false,
      sandbox: true,
    },
  });

  mainWindow.once('ready-to-show', () => {
    mainWindow.show();
  });

  // Open external links (like Product URLs on 1688/Alibaba) in default browser
  mainWindow.webContents.setWindowOpenHandler(({ url }) => {
    if (url.startsWith(baseUrl)) {
      return { action: 'allow' };
    }
    shell.openExternal(url);
    return { action: 'deny' };
  });

  mainWindow.webContents.on('before-input-event', (event, input) => {
    if (input.type === 'keyDown' && input.control && !input.alt && !input.shift && input.key.toLowerCase() === 'p') {
      event.preventDefault();
      savePdfFromShortcut(mainWindow);
    }
  });

  mainWindow.loadURL(`${baseUrl}/index.php`);

  mainWindow.on('closed', () => {
    mainWindow = null;
  });
}

// Native PDF export using Chromium's printToPDF — preserves 100% real clickable URI links
async function savePdfWithDialog(win, defaultFilename) {
  if (!win) return { ok: false, error: 'Window not available' };

  const safeName = String(defaultFilename || 'invoice.pdf').replace(/[<>:"/\\|?*]+/g, '-');
  const documentsDir = app.getPath('documents');
  // Windows asks to replace an existing file instead of adding a (1) suffix.
  // Pick the next free name so exporting the same invoice twice in one day stays safe.
  const baseName = safeName.replace(/\.pdf$/i, '');
  let uniqueName = `${baseName}.pdf`;
  let copyIndex = 1;
  while (fs.existsSync(path.join(documentsDir, uniqueName))) {
    uniqueName = `${baseName} (${copyIndex}).pdf`;
    copyIndex++;
  }
  const { canceled, filePath } = await dialog.showSaveDialog(win, {
    title: 'Save Invoice PDF',
    defaultPath: path.join(documentsDir, uniqueName),
    filters: [{ name: 'PDF Document', extensions: ['pdf'] }],
  });

  if (canceled || !filePath) {
    return { ok: false, canceled: true };
  }

  try {
    const pdfBuffer = await win.webContents.printToPDF({
      pageSize: 'A4',
      landscape: false,
      printBackground: true,
      preferCSSPageSize: true,
      margins: {
        top: 0,
        bottom: 0,
        left: 0,
        right: 0,
      },
    });
    fs.writeFileSync(filePath, pdfBuffer);
    shell.openPath(filePath);
    return { ok: true, filePath };
  } catch (err) {
    dialog.showErrorBox('PDF Export Error', err.message || String(err));
    return { ok: false, error: err.message || String(err) };
  }
}

ipcMain.handle('save-pdf', async (event, defaultFilename) => {
  const win = BrowserWindow.fromWebContents(event.sender);
  return savePdfWithDialog(win, defaultFilename);
});

// Ctrl+P: save through Chromium printToPDF instead of the Windows print dialog,
// because Microsoft Print to PDF removes all hyperlinks.
async function savePdfFromShortcut(win) {
  if (!win) return;
  let defaultName = 'invoice.pdf';
  try {
    const suggested = await win.webContents.executeJavaScript('(document.body && document.body.getAttribute("data-pdf-filename")) || ""');
    if (suggested) {
      defaultName = suggested;
    } else {
      const title = await win.webContents.executeJavaScript('document.title || ""');
      const match = String(title).match(/Invoice\s+([A-Za-z0-9._-]+)/i);
      if (match) defaultName = `invoice-${match[1]}.pdf`;
    }
  } catch (_) {}
  await savePdfWithDialog(win, defaultName);
}

// Single-instance lock so two copies don't fight over the same database
const gotLock = app.requestSingleInstanceLock();
if (!gotLock) {
  app.quit();
} else {
  app.on('second-instance', () => {
    if (mainWindow) {
      if (mainWindow.isMinimized()) mainWindow.restore();
      mainWindow.focus();
    }
  });

  app.whenReady().then(async () => {
    try {
      const baseUrl = await startPhpServer();
      createWindow(baseUrl);
    } catch (err) {
      dialog.showErrorBox('YBT Procurement — Startup Error', err.message || String(err));
      app.quit();
    }
  });

  app.on('before-quit', stopPhpServer);
  app.on('window-all-closed', () => {
    stopPhpServer();
    app.quit();
  });
}
