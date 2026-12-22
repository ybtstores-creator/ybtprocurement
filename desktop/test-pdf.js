const { app, BrowserWindow } = require('electron');
const path = require('path');
const fs = require('fs');
const { spawn } = require('child_process');
const http = require('http');

app.whenReady().then(async () => {
  const appDir = path.resolve('YBT-PROCUREMENT');
  const phpBin = 'C:\\Users\\HP\\php\\php.exe';
  const extDir = 'C:\\Users\\HP\\php\\ext';
  const dataDir = path.join(process.env.APPDATA, 'YBT Procurement');
  const port = 18995;
  const php = spawn(phpBin, ['-n', '-d', `extension_dir=${extDir}`, '-d', 'extension=pdo_sqlite', '-d', 'extension=sqlite3', '-d', 'extension=mbstring', '-d', 'extension=fileinfo', '-S', `127.0.0.1:${port}`, '-t', appDir, path.join(appDir, 'router.php')], {
    cwd: appDir,
    env: { ...process.env, YBT_DATA_DIR: dataDir },
    windowsHide: true
  });

  await new Promise(r => setTimeout(r, 900));

  const win = new BrowserWindow({ show: false, webPreferences: { preload: path.resolve('desktop/preload.js'), contextIsolation: true, sandbox: true } });
  // Bypass login in test by hitting export_pdf or logging in first
  await win.loadURL(`http://127.0.0.1:${port}/login.php`);
  await win.webContents.executeJavaScript(`
    document.getElementById('loginIdentifier').value = 'admin';
    document.getElementById('loginPassword').value = 'password123';
    document.querySelector('form').submit();
  `);
  await new Promise(r => setTimeout(r, 1000));
  await win.loadURL(`http://127.0.0.1:${port}/export_pdf.php?id=3`);
  await new Promise(r => setTimeout(r, 800));

  const hasBridge = await win.webContents.executeJavaScript('Boolean(window.ybtDesktop && window.ybtDesktop.savePDF)');
  const linkCount = await win.webContents.executeJavaScript('document.querySelectorAll("a.pdf-product-link").length');
  const pdfBuf = await win.webContents.printToPDF({ pageSize: 'A4', landscape: false, printBackground: true, preferCSSPageSize: true, margins: { top: 0, bottom: 0, left: 0, right: 0 } });
  const pdfStr = pdfBuf.toString('latin1');
  const uriMatches = (pdfStr.match(/\/URI\s*\(/g) || []).length;
  const linkAnnotMatches = (pdfStr.match(/\/Subtype\s*\/Link/g) || []).length;
  console.log({ hasBridge, linkCount, pdfBytes: pdfBuf.length, uriMatches, linkAnnotMatches });

  php.kill();
  app.quit();
});
