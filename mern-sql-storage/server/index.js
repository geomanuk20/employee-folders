import express from 'express';
import cors from 'cors';
import multer from 'multer';
import path from 'path';
import { fileURLToPath } from 'url';
import { pool, initSchema } from './db.js';

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);

const app = express();
const PORT = Number(process.env.PORT || 5000);

// Store uploaded file buffer in memory so it is written directly to SQL LONGBLOB.
const upload = multer({
  storage: multer.memoryStorage(),
  limits: { fileSize: 50 * 1024 * 1024 }, // 50 MB limit
});

app.use(cors());
app.use(express.json());

app.get('/api/health', async (_req, res) => {
  try {
    await pool.query('SELECT 1');
    res.json({ ok: true, storage: 'MySQL/MariaDB SQL (LONGBLOB)' });
  } catch (err) {
    res.status(500).json({ ok: false, error: err.message });
  }
});

// List folders and breadcrumbs for a given parentId (null/0 for root).
app.get('/api/folders', async (req, res) => {
  try {
    const rawParent = req.query.parentId;
    const parentId = rawParent && Number(rawParent) > 0 ? Number(rawParent) : null;

    const [folders] = parentId
      ? await pool.query('SELECT * FROM folders WHERE parent_id = ? ORDER BY name ASC', [parentId])
      : await pool.query('SELECT * FROM folders WHERE parent_id IS NULL ORDER BY name ASC');

    const breadcrumbs = [];
    let cursor = parentId;
    const visited = new Set();
    while (cursor && !visited.has(cursor)) {
      visited.add(cursor);
      const [rows] = await pool.query('SELECT * FROM folders WHERE id = ?', [cursor]);
      if (!rows.length) break;
      breadcrumbs.unshift(rows[0]);
      cursor = rows[0].parent_id;
    }

    res.json({ folders, breadcrumbs });
  } catch (err) {
    res.status(500).json({ error: err.message });
  }
});

// Create a new folder.
app.post('/api/folders', async (req, res) => {
  try {
    const { name, parent_id, department = '', employee_name = '' } = req.body;
    if (!name || !String(name).trim()) {
      return res.status(400).json({ error: 'Folder name is required' });
    }
    const parentId = parent_id && Number(parent_id) > 0 ? Number(parent_id) : null;

    const [result] = await pool.query(
      'INSERT INTO folders (name, parent_id, department, employee_name) VALUES (?, ?, ?, ?)',
      [String(name).trim(), parentId, String(department).trim(), String(employee_name).trim()]
    );
    const [rows] = await pool.query('SELECT * FROM folders WHERE id = ?', [result.insertId]);
    res.status(201).json(rows[0]);
  } catch (err) {
    res.status(500).json({ error: err.message });
  }
});

// Delete a folder (cascades to subfolders and files in SQL).
app.delete('/api/folders/:id', async (req, res) => {
  try {
    const folderId = Number(req.params.id);
    await pool.query('DELETE FROM folders WHERE id = ?', [folderId]);
    res.json({ deleted: true });
  } catch (err) {
    res.status(500).json({ error: err.message });
  }
});

// List files in a folder (metadata only, excludes LONGBLOB).
app.get('/api/folders/:id/files', async (req, res) => {
  try {
    const folderId = Number(req.params.id);
    const [files] = await pool.query(
      'SELECT id, folder_id, title, file_name, mime_type, file_size, created_at FROM files WHERE folder_id = ? ORDER BY created_at DESC',
      [folderId]
    );
    res.json({ files });
  } catch (err) {
    res.status(500).json({ error: err.message });
  }
});

// Upload a file directly into SQL LONGBLOB storage.
app.post('/api/folders/:id/files', upload.single('file'), async (req, res) => {
  try {
    const folderId = Number(req.params.id);
    if (!req.file) {
      return res.status(400).json({ error: 'No file uploaded' });
    }
    const title = req.body.title && String(req.body.title).trim()
      ? String(req.body.title).trim()
      : req.file.originalname;

    const [result] = await pool.query(
      'INSERT INTO files (folder_id, title, file_name, mime_type, file_size, file_data) VALUES (?, ?, ?, ?, ?, ?)',
      [folderId, title, req.file.originalname, req.file.mimetype, req.file.size, req.file.buffer]
    );

    const [rows] = await pool.query(
      'SELECT id, folder_id, title, file_name, mime_type, file_size, created_at FROM files WHERE id = ?',
      [result.insertId]
    );
    res.status(201).json(rows[0]);
  } catch (err) {
    res.status(500).json({ error: err.message });
  }
});

// Download a file directly from SQL LONGBLOB storage.
app.get('/api/files/:id/download', async (req, res) => {
  try {
    const fileId = Number(req.params.id);
    const [rows] = await pool.query('SELECT * FROM files WHERE id = ?', [fileId]);
    if (!rows.length) {
      return res.status(404).json({ error: 'File not found' });
    }
    const file = rows[0];
    res.setHeader('Content-Type', file.mime_type || 'application/octet-stream');
    res.setHeader('Content-Disposition', `attachment; filename="${path.basename(file.file_name)}"`);
    res.send(file.file_data);
  } catch (err) {
    res.status(500).json({ error: err.message });
  }
});

// Delete a file from SQL storage.
app.delete('/api/files/:id', async (req, res) => {
  try {
    const fileId = Number(req.params.id);
    await pool.query('DELETE FROM files WHERE id = ?', [fileId]);
    res.json({ deleted: true });
  } catch (err) {
    res.status(500).json({ error: err.message });
  }
});

// Serve built React frontend if present.
const clientDist = path.resolve(__dirname, '../client/dist');
app.use(express.static(clientDist));
app.get('*', (req, res, next) => {
  if (req.path.startsWith('/api/')) return next();
  res.sendFile(path.join(clientDist, 'index.html'), (err) => {
    if (err) res.status(404).send('Frontend not built yet.');
  });
});

initSchema()
  .then(() => {
    app.listen(PORT, '127.0.0.1', () => {
      console.log(`Express + SQL storage server running at http://127.0.0.1:${PORT}`);
    });
  })
  .catch((err) => {
    console.error('Failed to initialize SQL schema:', err);
    process.exit(1);
  });
