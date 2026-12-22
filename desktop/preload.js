const { contextBridge, ipcRenderer } = require('electron');

contextBridge.exposeInMainWorld('ybtDesktop', {
  isDesktop: true,
  savePDF: (defaultFilename) => ipcRenderer.invoke('save-pdf', defaultFilename),
});
