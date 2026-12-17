/**
 * Optional Cloudflare Worker D1 API Proxy
 * Use if you prefer routing PHP -> Worker -> D1 binding instead of direct Cloudflare D1 REST API.
 */
export default {
  async fetch(request, env) {
    const url = new URL(request.url);

    if (request.method === 'GET' && url.pathname === '/health') {
      try {
        const res = await env.DB.prepare('SELECT 1 AS ok').all();
        return Response.json({ success: true, ok: res.results?.[0]?.ok === 1 });
      } catch (err) {
        return Response.json({ success: false, error: err.message }, { status: 500 });
      }
    }

    if (request.method !== 'POST' || url.pathname !== '/query') {
      return Response.json({ success: false, error: 'Not found' }, { status: 404 });
    }

    const authHeader = request.headers.get('Authorization') || '';
    const expected = `Bearer ${env.D1_API_SECRET}`;
    if (!env.D1_API_SECRET || authHeader !== expected) {
      return Response.json({ success: false, error: 'Unauthorized' }, { status: 401 });
    }

    try {
      const body = await request.json();
      const sql = typeof body.sql === 'string' ? body.sql : '';
      const params = Array.isArray(body.params) ? body.params : [];

      if (!sql.trim()) {
        return Response.json({ success: false, error: 'Missing SQL statement' }, { status: 400 });
      }

      let stmt = env.DB.prepare(sql);
      if (params.length > 0) {
        stmt = stmt.bind(...params);
      }

      const result = await stmt.all();
      return Response.json({
        success: true,
        result: {
          results: result.results || [],
          meta: result.meta || {},
        },
      });
    } catch (err) {
      return Response.json({ success: false, error: err.message }, { status: 400 });
    }
  },
};
