import { useEffect, useState } from 'react';

function formatBytes(bytes) {
  if (!bytes) return '0 B';
  const units = ['B', 'KB', 'MB', 'GB'];
  const i = Math.min(Math.floor(Math.log(bytes) / Math.log(1024)), units.length - 1);
  return `${(bytes / 1024 ** i).toFixed(i === 0 ? 0 : 1)} ${units[i]}`;
}

export default function App() {
  const [currentFolderId, setCurrentFolderId] = useState(null);
  const [folders, setFolders] = useState([]);
  const [breadcrumbs, setBreadcrumbs] = useState([]);
  const [files, setFiles] = useState([]);
  const [status, setStatus] = useState('');
  const [loading, setLoading] = useState(false);

  // Create folder form state
  const [folderName, setFolderName] = useState('');
  const [department, setDepartment] = useState('');
  const [employeeName, setEmployeeName] = useState('');

  // Upload file form state
  const [fileTitle, setFileTitle] = useState('');
  const [selectedFile, setSelectedFile] = useState(null);

  async function loadDirectory(folderId) {
    setLoading(true);
    try {
      const query = folderId ? `?parentId=${folderId}` : '';
      const folderRes = await fetch(`/api/folders${query}`);
      const folderData = await folderRes.json();
      setFolders(folderData.folders || []);
      setBreadcrumbs(folderData.breadcrumbs || []);

      if (folderId) {
        const filesRes = await fetch(`/api/folders/${folderId}/files`);
        const filesData = await filesRes.json();
        setFiles(filesData.files || []);
      } else {
        setFiles([]);
      }
    } catch (err) {
      setStatus(`Error: ${err.message}`);
    } finally {
      setLoading(false);
    }
  }

  useEffect(() => {
    loadDirectory(currentFolderId);
  }, [currentFolderId]);

  async function handleCreateFolder(e) {
    e.preventDefault();
    if (!folderName.trim()) return;
    setStatus('');
    const res = await fetch('/api/folders', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        name: folderName,
        parent_id: currentFolderId,
        department,
        employee_name: employeeName,
      }),
    });
    if (res.ok) {
      setFolderName('');
      setDepartment('');
      setEmployeeName('');
      setStatus('Folder saved to SQL database.');
      loadDirectory(currentFolderId);
    } else {
      const err = await res.json();
      setStatus(`Error: ${err.error}`);
    }
  }

  async function handleUploadFile(e) {
    e.preventDefault();
    if (!currentFolderId || !selectedFile) return;
    setStatus('');
    const formData = new FormData();
    formData.append('title', fileTitle);
    formData.append('file', selectedFile);

    const res = await fetch(`/api/folders/${currentFolderId}/files`, {
      method: 'POST',
      body: formData,
    });
    if (res.ok) {
      setFileTitle('');
      setSelectedFile(null);
      e.target.reset();
      setStatus('File uploaded directly into SQL LONGBLOB storage.');
      loadDirectory(currentFolderId);
    } else {
      const err = await res.json();
      setStatus(`Error: ${err.error}`);
    }
  }

  async function handleDeleteFolder(id) {
    if (!confirm('Delete this folder and all files inside it?')) return;
    await fetch(`/api/folders/${id}`, { method: 'DELETE' });
    setStatus('Folder deleted from SQL.');
    loadDirectory(currentFolderId);
  }

  async function handleDeleteFile(id) {
    if (!confirm('Delete this file from SQL storage?')) return;
    await fetch(`/api/files/${id}`, { method: 'DELETE' });
    setStatus('File deleted from SQL.');
    loadDirectory(currentFolderId);
  }

  return (
    <div className="container">
      <header className="header">
        <div>
          <h1>Employee Digital Folders</h1>
          <p className="subtitle">React + Express + Node.js with MySQL/MariaDB SQL Storage (LONGBLOB)</p>
        </div>
        <span className="pill">SQL Storage Active</span>
      </header>

      {status && <div className="banner">{status}</div>}

      <nav className="breadcrumbs">
        <button className="link-btn" onClick={() => setCurrentFolderId(null)}>
          Root Directory
        </button>
        {breadcrumbs.map((crumb) => (
          <span key={crumb.id}>
            <span className="sep">/</span>
            <button className="link-btn" onClick={() => setCurrentFolderId(crumb.id)}>
              {crumb.name}
            </button>
          </span>
        ))}
      </nav>

      <div className="grid">
        <form className="card" onSubmit={handleCreateFolder}>
          <h2>Create Digital Folder</h2>
          <label>
            Folder Name
            <input
              type="text"
              required
              value={folderName}
              onChange={(e) => setFolderName(e.target.value)}
              placeholder="e.g. Jane Smith - Onboarding"
            />
          </label>
          <label>
            Department
            <input
              type="text"
              value={department}
              onChange={(e) => setDepartment(e.target.value)}
              placeholder="e.g. Engineering, HR, Finance"
            />
          </label>
          <label>
            Employee Name
            <input
              type="text"
              value={employeeName}
              onChange={(e) => setEmployeeName(e.target.value)}
              placeholder="e.g. Jane Smith"
            />
          </label>
          <button type="submit" className="btn-primary">Create Folder</button>
        </form>

        <div className="card">
          <h2>Upload File to SQL Storage</h2>
          {currentFolderId ? (
            <form onSubmit={handleUploadFile}>
              <label>
                Document Title (optional)
                <input
                  type="text"
                  value={fileTitle}
                  onChange={(e) => setFileTitle(e.target.value)}
                  placeholder="e.g. Signed NDA 2026"
                />
              </label>
              <label>
                Select File (stored as SQL LONGBLOB)
                <input
                  type="file"
                  required
                  onChange={(e) => setSelectedFile(e.target.files?.[0] || null)}
                />
              </label>
              <button type="submit" className="btn-primary">Upload to SQL</button>
            </form>
          ) : (
            <p className="muted">Open a folder below to upload files into SQL storage.</p>
          )}
        </div>
      </div>

      <section className="card">
        <h2>Folders {loading && <small className="muted">(loading...)</small>}</h2>
        {folders.length === 0 ? (
          <p className="muted">No folders in this directory.</p>
        ) : (
          <table>
            <thead>
              <tr>
                <th>Folder</th>
                <th>Department</th>
                <th>Employee</th>
                <th>Actions</th>
              </tr>
            </thead>
            <tbody>
              {folders.map((folder) => (
                <tr key={folder.id}>
                  <td>
                    <button className="link-btn strong" onClick={() => setCurrentFolderId(folder.id)}>
                      📁 {folder.name}
                    </button>
                  </td>
                  <td>{folder.department || '—'}</td>
                  <td>{folder.employee_name || '—'}</td>
                  <td className="actions">
                    <button className="btn-sm" onClick={() => setCurrentFolderId(folder.id)}>Open</button>
                    <button className="btn-sm danger" onClick={() => handleDeleteFolder(folder.id)}>Delete</button>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        )}
      </section>

      {currentFolderId && (
        <section className="card">
          <h2>Files in Folder (Stored in SQL)</h2>
          {files.length === 0 ? (
            <p className="muted">No files in this folder yet.</p>
          ) : (
            <table>
              <thead>
                <tr>
                  <th>Title</th>
                  <th>File Name</th>
                  <th>Size</th>
                  <th>Actions</th>
                </tr>
              </thead>
              <tbody>
                {files.map((file) => (
                  <tr key={file.id}>
                    <td><strong>{file.title}</strong></td>
                    <td>{file.file_name}</td>
                    <td>{formatBytes(file.file_size)}</td>
                    <td className="actions">
                      <a className="btn-sm" href={`/api/files/${file.id}/download`}>Download</a>
                      <button className="btn-sm danger" onClick={() => handleDeleteFile(file.id)}>Delete</button>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          )}
        </section>
      )}
    </div>
  );
}
