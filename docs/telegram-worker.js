/**
 * Opalina Shopee Sync – bot Telegram chạy trên Cloudflare Workers.
 *
 * - Mỗi sáng (Cron Trigger) gửi file Excel kế toán của ngày hôm qua vào nhóm
 *   Telegram, nếu ngày đó đã chốt sổ và có phát sinh (đơn mới, hủy, giao thất
 *   bại, trả hàng). Nếu tới giờ cảnh báo mà chưa chốt sổ được thì báo lý do.
 * - Lệnh trong chat: /baocao, /tonghop, /trangthai, /chatid, /help.
 *
 * Biến môi trường (đặt bằng `wrangler secret put` hoặc trong Dashboard):
 *   WP_BASE            https://opalina.vn  (không có dấu / ở cuối)
 *   OPL_TOKEN          khóa API tạo trong Shopee Sync → Cài đặt → API cho bot
 *   TG_BOT_TOKEN       token bot lấy từ @BotFather
 *   TG_CHAT_ID         chat id nhận báo cáo; nhiều chat cách nhau dấu phẩy
 *   TG_WEBHOOK_SECRET  chuỗi ngẫu nhiên, dùng khi đặt webhook (bắt buộc nếu dùng lệnh)
 * Tùy chọn:
 *   WARN_HOUR          giờ Việt Nam bắt đầu cảnh báo "chưa chốt sổ" (mặc định 11)
 *   NOTIFY_EMPTY       "1" để vẫn nhắn khi ngày không có phát sinh
 *   OPL_STATE          KV namespace: nhớ ngày đã gửi, cho phép chạy nhiều cron
 *                      trong ngày và tự gửi bù những ngày bị lỡ (7 ngày gần nhất).
 *
 * Bot chỉ đọc dữ liệu. Khóa API chỉ gọi được /bot/* và có thể thu hồi bất cứ lúc nào.
 */

const API_PATH = '/wp-json/opalina-shopee/v1/bot';
const VN_OFFSET_MS = 7 * 3600 * 1000;
const EVENTS = ['invoice', 'cancel', 'failed_delivery', 'return'];
const CATCH_UP_DAYS = 7;

export default {
  async scheduled(event, env, ctx) {
    ctx.waitUntil(
      runDaily(env).catch((err) => notifyError(env, 'Gửi báo cáo tự động', err)),
    );
  },

  async fetch(request, env, ctx) {
    const url = new URL(request.url);
    if (request.method === 'POST' && url.pathname === '/telegram') {
      const secret = request.headers.get('X-Telegram-Bot-Api-Secret-Token') || '';
      if (!env.TG_WEBHOOK_SECRET || !safeEqual(secret, env.TG_WEBHOOK_SECRET)) {
        return new Response('forbidden', { status: 403 });
      }
      let update = null;
      try {
        update = await request.json();
      } catch (e) {
        return new Response('ok');
      }
      // Trả lời Telegram ngay, xử lý lệnh ở nền.
      ctx.waitUntil(handleUpdate(update, env).catch((err) => console.error('update', err)));
      return new Response('ok');
    }
    return new Response('Not found', { status: 404 });
  },
};

/* ---------------------------------------------------------------- Cron -- */

async function runDaily(env) {
  const chats = chatIds(env);
  if (!chats.length) {
    throw new Error('Chưa đặt TG_CHAT_ID.');
  }
  const yesterday = vnDate(-1);
  const from = env.OPL_STATE ? vnDate(-CATCH_UP_DAYS) : yesterday;
  const res = await wp(env, `/accounting/days?from=${from}&to=${yesterday}`);

  for (const day of res.days) {
    if (day.status !== 'closed') {
      continue;
    }
    if (day.has_activity) {
      await once(env, `sent:${day.date}`, () => sendAccounting(env, chats, day.date));
    } else if (env.NOTIFY_EMPTY === '1') {
      await once(env, `empty:${day.date}`, () =>
        sendText(env, chats, `📭 Ngày ${vnLabel(day.date)}: không có đơn mới, hủy hay trả hàng trên Shopee.`),
      );
    }
  }

  const last = res.days.find((d) => d.date === yesterday);
  const warnHour = Number(env.WARN_HOUR || 11);
  if (last && last.status === 'open' && (!env.OPL_STATE || vnHour() >= warnHour)) {
    const status = await wp(env, '/status');
    await once(env, `warn:${yesterday}`, () =>
      sendText(
        env,
        chats,
        `⚠️ Chưa chốt sổ kế toán ngày ${vnLabel(yesterday)}.\nLý do: ${escapeHtml(status.yesterday_reason || 'chưa rõ')}\n` +
          'Kiểm tra Shopee Sync → Đồng bộ trên website. Bot sẽ gửi file khi chốt xong.',
      ),
    );
  }
}

/* ------------------------------------------------------------ Commands -- */

async function handleUpdate(update, env) {
  const msg = update.message || update.channel_post;
  if (!msg || typeof msg.text !== 'string') {
    return;
  }
  const chatId = String(msg.chat.id);
  const [head, ...args] = msg.text.trim().split(/\s+/);
  const command = head.toLowerCase().replace(/@.*$/, '');

  if (command === '/chatid') {
    await sendText(env, [chatId], `Chat id: <code>${escapeHtml(chatId)}</code>`);
    return;
  }
  if (!chatIds(env).includes(chatId)) {
    return; // Chat lạ: không trả lời.
  }

  try {
    switch (command) {
      case '/start':
      case '/help':
        await sendText(env, [chatId], helpText());
        break;
      case '/baocao': {
        const date = parseDate(args[0] || 'homqua');
        if (!date) {
          await sendText(env, [chatId], 'Ngày không hợp lệ. Ví dụ: /baocao 12/12/2026, /baocao homqua, /baocao homnay');
          break;
        }
        await sendAccounting(env, [chatId], date, true);
        break;
      }
      case '/tonghop': {
        const to = args[1] ? parseDate(args[1]) : vnDate(-1);
        const from = args[0] ? parseDate(args[0]) : shiftDate(to, -6);
        if (!from || !to) {
          await sendText(env, [chatId], 'Ngày không hợp lệ. Ví dụ: /tonghop 01/12/2026 12/12/2026');
          break;
        }
        await sendSummary(env, [chatId], from, to);
        break;
      }
      case '/trangthai':
        await sendText(env, [chatId], await statusText(env));
        break;
      default:
        if (command.startsWith('/')) {
          await sendText(env, [chatId], helpText());
        }
    }
  } catch (err) {
    await sendText(env, [chatId], `❌ ${escapeHtml(err.message)}`);
  }
}

function helpText() {
  return [
    '<b>Bot báo cáo Shopee – Opalina</b>',
    '/baocao [ngày] – file Excel kế toán của một ngày (mặc định hôm qua). Ngày: 12/12/2026, 12/12, 2026-12-12, homqua, homnay.',
    '/tonghop [từ] [đến] – báo cáo tổng hợp (mặc định 7 ngày tới hôm qua).',
    '/trangthai – tình trạng chốt sổ.',
    '/chatid – xem chat id.',
  ].join('\n');
}

/* ------------------------------------------------------------- Reports -- */

async function sendAccounting(env, chats, date, onDemand = false) {
  const rep = await wp(env, `/accounting?date=${date}`);
  if (rep.status === 'before_start' || rep.status === 'future') {
    await sendText(env, chats, `ℹ️ ${escapeHtml(rep.reason)}`);
    return;
  }
  if (onDemand && !rep.has_activity) {
    const note = rep.provisional ? ` (tạm tính: ${escapeHtml(rep.reason)})` : '';
    await sendText(env, chats, `📭 Ngày ${vnLabel(date)} không có phát sinh${note}.`);
    return;
  }
  const file = await wpFile(env, `/accounting/file?date=${date}`);
  await sendDocument(env, chats, file, accountingCaption(rep));
}

async function sendSummary(env, chats, from, to) {
  const rep = await wp(env, `/summary?from=${from}&to=${to}`);
  const t = rep.totals;
  const caption = [
    `📈 <b>Tổng hợp Shopee ${vnLabel(from)} – ${vnLabel(to)}</b>`,
    `Đơn mới: ${t.new_count} – ${money(t.new_value)}`,
    `Hủy trước giao: ${t.cancel_count} – ${money(t.cancel_value)}`,
    `Giao thất bại: ${t.failed_count} – ${money(t.failed_value)}`,
    `Trả hàng: ${t.refund_count} – ${money(t.refund_value)}`,
    `<b>Còn lại: ${money(t.net_value)}</b>`,
  ].join('\n');
  const file = await wpFile(env, `/summary/file?from=${from}&to=${to}`);
  await sendDocument(env, chats, file, caption);
}

function accountingCaption(rep) {
  const lines = [`📊 <b>Báo cáo kế toán Shopee ${vnLabel(rep.date)}</b>`];
  if (rep.shop && rep.shop.name) {
    lines.push(`Shop: ${escapeHtml(rep.shop.name)}`);
  }
  lines.push(rep.status === 'closed' ? '✅ Đã chốt sổ' : `⏳ TẠM TÍNH – ${escapeHtml(rep.reason)}`);
  for (const ev of EVENTS) {
    const s = rep.summary[ev];
    if (s) {
      lines.push(`• ${escapeHtml(s.label)}: ${s.count}${s.count ? ' – ' + money(s.amount) : ''}`);
    }
  }
  const caption = lines.join('\n');
  return caption.length > 1000 ? caption.slice(0, 1000) : caption;
}

async function statusText(env) {
  const s = await wp(env, '/status');
  return [
    `<b>Sổ kế toán Shopee</b>${s.shop && s.shop.name ? ' – ' + escapeHtml(s.shop.name) : ''}`,
    `Bắt đầu sổ: ${vnLabel(s.start_date)}`,
    `Đã chốt đến: ${s.last_closed ? vnLabel(s.last_closed) : 'chưa chốt ngày nào'}`,
    s.yesterday_ready || s.last_closed >= vnDate(-1)
      ? 'Hôm qua: sẵn sàng / đã chốt.'
      : `Hôm qua chưa chốt được: ${escapeHtml(s.yesterday_reason)}`,
    `File kèm thông tin người mua: ${s.include_buyer ? 'có' : 'không'}`,
  ].join('\n');
}

/* ---------------------------------------------------------- WordPress -- */

function apiUrl(env, path) {
  const base = String(env.WP_BASE || '').replace(/\/+$/, '');
  if (!base.startsWith('https://')) {
    throw new Error('WP_BASE phải là địa chỉ https:// của website.');
  }
  return base + API_PATH + path;
}

// Khóa chỉ gửi tới đúng địa chỉ https:// của website: không đi theo chuyển hướng (khóa có thể bị gửi sang nơi khác),
// không dùng bộ nhớ đệm (luôn lấy số liệu mới).
const WP_FETCH = { cache: 'no-store', redirect: 'manual' };

function redirected(res) {
  return res.status >= 300 && res.status < 400
    ? new Error(`Website chuyển hướng (HTTP ${res.status}): kiểm tra WP_BASE, đúng https:// và có/không www như website.`)
    : null;
}

async function wp(env, path) {
  const res = await fetch(apiUrl(env, path), {
    ...WP_FETCH,
    headers: { 'X-Opl-Token': env.OPL_TOKEN, Accept: 'application/json' },
  });
  const moved = redirected(res);
  if (moved) {
    throw moved;
  }
  const text = await res.text();
  let data = null;
  try {
    data = JSON.parse(text);
  } catch (e) {
    data = null;
  }
  if (!res.ok) {
    throw new Error(`Website trả lỗi ${res.status}: ${(data && data.message) || 'không rõ'}`);
  }
  if (!data) {
    throw new Error('Website không trả JSON (có thể bị tường lửa/WAF chặn).');
  }
  return data;
}

async function wpFile(env, path) {
  const res = await fetch(apiUrl(env, path), { ...WP_FETCH, headers: { 'X-Opl-Token': env.OPL_TOKEN } });
  const moved = redirected(res);
  if (moved) {
    throw moved;
  }
  const type = res.headers.get('Content-Type') || '';
  if (!res.ok || !type.includes('spreadsheetml')) {
    let message = `HTTP ${res.status}`;
    try {
      message = (await res.json()).message || message;
    } catch (e) {
      // giữ message mặc định
    }
    throw new Error(`Không tải được file Excel: ${message}`);
  }
  const disposition = res.headers.get('Content-Disposition') || '';
  const match = /filename="([^"]+)"/.exec(disposition);
  return {
    blob: new Blob([await res.arrayBuffer()], { type }),
    name: match ? match[1] : 'bao-cao-shopee.xlsx',
  };
}

/* ----------------------------------------------------------- Telegram -- */

async function tg(env, method, body, json = true) {
  const res = await fetch(`https://api.telegram.org/bot${env.TG_BOT_TOKEN}/${method}`, {
    method: 'POST',
    headers: json ? { 'Content-Type': 'application/json' } : undefined,
    body: json ? JSON.stringify(body) : body,
  });
  const data = await res.json().catch(() => ({}));
  if (!data.ok) {
    throw new Error(`Telegram ${method}: ${data.description || res.status}`);
  }
  return data.result;
}

async function sendText(env, chats, text) {
  for (const chat of chats) {
    await tg(env, 'sendMessage', {
      chat_id: chat,
      text,
      parse_mode: 'HTML',
      disable_web_page_preview: true,
    });
  }
}

async function sendDocument(env, chats, file, caption) {
  for (const chat of chats) {
    const form = new FormData();
    form.append('chat_id', chat);
    form.append('caption', caption);
    form.append('parse_mode', 'HTML');
    form.append('document', file.blob, file.name);
    await tg(env, 'sendDocument', form, false);
  }
}

async function notifyError(env, what, err) {
  console.error(what, err);
  const chats = chatIds(env);
  if (chats.length) {
    await sendText(env, [chats[0]], `❌ ${escapeHtml(what)} lỗi: ${escapeHtml(err.message)}`).catch(() => {});
  }
}

/* ------------------------------------------------------------- Helpers -- */

function chatIds(env) {
  return String(env.TG_CHAT_ID || '')
    .split(',')
    .map((s) => s.trim())
    .filter(Boolean);
}

/** Làm một việc đúng một lần mỗi khóa (cần KV OPL_STATE; không có KV thì luôn làm). */
async function once(env, key, fn) {
  const kv = env.OPL_STATE;
  if (kv && (await kv.get(key))) {
    return;
  }
  await fn();
  if (kv) {
    await kv.put(key, '1', { expirationTtl: 60 * 60 * 24 * 45 });
  }
}

/** Ngày theo giờ Việt Nam, lệch `days` ngày so với hôm nay (Y-m-d). */
function vnDate(days = 0) {
  return new Date(Date.now() + VN_OFFSET_MS + days * 86400000).toISOString().slice(0, 10);
}

function vnHour() {
  return new Date(Date.now() + VN_OFFSET_MS).getUTCHours();
}

function shiftDate(date, days) {
  return new Date(Date.parse(date + 'T00:00:00Z') + days * 86400000).toISOString().slice(0, 10);
}

/** "12/12/2026", "12/12", "2026-12-12", "homqua", "homnay" → Y-m-d. */
function parseDate(text) {
  const t = String(text || '')
    .toLowerCase()
    .normalize('NFD')
    .replace(/[̀-ͯ]/g, '')
    .replace(/đ/g, 'd')
    .replace(/\s+/g, '');
  if (t === 'homnay' || t === 'today') return vnDate(0);
  if (t === 'homqua' || t === 'yesterday') return vnDate(-1);
  let y, m, d;
  let match = /^(\d{4})-(\d{1,2})-(\d{1,2})$/.exec(t);
  if (match) {
    [, y, m, d] = match;
  } else if ((match = /^(\d{1,2})[/.-](\d{1,2})(?:[/.-](\d{4}))?$/.exec(t))) {
    [, d, m, y] = match;
    y = y || vnDate(0).slice(0, 4);
  } else {
    return null;
  }
  const iso = `${y}-${String(m).padStart(2, '0')}-${String(d).padStart(2, '0')}`;
  const check = new Date(iso + 'T00:00:00Z');
  return !Number.isNaN(check.getTime()) && check.toISOString().slice(0, 10) === iso ? iso : null;
}

function vnLabel(date) {
  const [y, m, d] = String(date).split('-');
  return d && m && y ? `${d}/${m}/${y}` : String(date);
}

function money(value) {
  const n = Math.round(Number(value) || 0);
  const sign = n < 0 ? '-' : '';
  return sign + String(Math.abs(n)).replace(/\B(?=(\d{3})+(?!\d))/g, '.') + ' ₫';
}

function escapeHtml(text) {
  return String(text).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
}

function safeEqual(a, b) {
  if (a.length !== b.length) return false;
  let diff = 0;
  for (let i = 0; i < a.length; i++) diff |= a.charCodeAt(i) ^ b.charCodeAt(i);
  return diff === 0;
}
