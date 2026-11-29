// ════════════════════════════════════════════════════════════════════
//  AthenianKeys · Ειδοποίηση για νέο αίτημα (Supabase Edge Function)
//
//  Καλείται από Database Webhook (INSERT στον πίνακα requests) και στέλνει:
//   • push στο κινητό μέσω ntfy (εφαρμογή ntfy, θέμα NTFY_TOPIC)
//   • email μέσω Resend (RESEND_API_KEY → NOTIFY_EMAIL)
//
//  Μυστικά (Supabase → Edge Functions → Secrets):
//   WEBHOOK_SECRET   τυχαία φράση· η ίδια μπαίνει ως header «x-webhook-secret» στο webhook
//   NTFY_TOPIC       μακρύ, τυχαίο όνομα θέματος (π.χ. ak-7f3k9q2m…) — λειτουργεί σαν κωδικός
//   RESEND_API_KEY   κλειδί από resend.com (προαιρετικό: χωρίς αυτό στέλνεται μόνο push)
//   NOTIFY_EMAIL     email παραλήπτη (π.χ. το δικό σας)
//   NOTIFY_FROM      αποστολέας, π.χ. "AthenianKeys <alerts@atheniankeys.gr>" (επαληθευμένο domain στο Resend)
//   ADMIN_URL        π.χ. https://atheniankeys.gr/admin/ (σύνδεσμος στην ειδοποίηση)
// ════════════════════════════════════════════════════════════════════

const PLAN: Record<string, string> = { "day-key": "The Day Key", "weekend-key": "The Weekend Key", "master-key": "The Master Key" };
const esc = (s: unknown) => String(s ?? "").replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]!));

Deno.serve(async (req) => {
  if (req.method !== "POST") return new Response("method", { status: 405 });
  const secret = Deno.env.get("WEBHOOK_SECRET");
  if (!secret || req.headers.get("x-webhook-secret") !== secret) return new Response("forbidden", { status: 403 });

  const body = await req.json().catch(() => null);
  const r = body?.record;
  if (body?.type !== "INSERT" || body?.table !== "requests" || !r) return new Response("ignored");

  const admin = Deno.env.get("ADMIN_URL") || "";
  const plan = r.plan ? (PLAN[r.plan] || r.plan) : null;
  const services = (r.services || []).join(", ");
  const title = `Νέο αίτημα · ${r.full_name}`;
  const lines = [
    plan ? `Πλάνο: ${plan}` : null,
    `Υπηρεσίες: ${services}`,
    r.region ? `Προορισμός: ${r.region}` : null,
    r.travel_date ? `Ταξίδι: ${r.travel_date}${r.guests ? ` · ${r.guests} άτομα` : ""}` : null,
    `Τηλ.: ${r.phone}`,
    r.notes ? `«${String(r.notes).slice(0, 180)}»` : null,
  ].filter(Boolean) as string[];
  const out: Record<string, unknown> = {};

  // 1. Push (ntfy)
  const topic = Deno.env.get("NTFY_TOPIC");
  if (topic) {
    const res = await fetch(`https://ntfy.sh/${encodeURIComponent(topic)}`, {
      method: "POST",
      headers: { Title: encodeURIComponent(title), Tags: "key", Priority: "high", ...(admin ? { Click: admin + "#requests" } : {}), "Content-Type": "text/plain; charset=utf-8" },
      body: lines.join("\n") + `\n${r.ref}`,
    }).catch((e) => ({ ok: false, status: String(e) }));
    out.push = (res as Response).ok ? "sent" : `failed ${(res as Response).status}`;
  }

  // 2. Email (Resend)
  const key = Deno.env.get("RESEND_API_KEY"), to = Deno.env.get("NOTIFY_EMAIL");
  if (key && to) {
    const html = `<div style="font-family:Arial,sans-serif;color:#14335C;max-width:520px">
      <h2 style="font-weight:400;margin:0 0 6px">Νέο αίτημα</h2>
      <p style="color:#5B6B82;margin:0 0 16px">${esc(r.ref)}</p>
      <table style="border-collapse:collapse;font-size:14px">
        ${[["Πελάτης", r.full_name], ["Τηλέφωνο", r.phone], ["Email", r.email], ["Πλάνο", plan], ["Υπηρεσίες", services], ["Προορισμός", r.region], ["Ημ/νία ταξιδιού", r.travel_date], ["Άτομα", r.guests], ["Λεπτομέρειες", r.notes]]
          .filter(([, v]) => v).map(([k, v]) => `<tr><td style="padding:6px 14px 6px 0;color:#5B6B82;vertical-align:top">${k}</td><td style="padding:6px 0;white-space:pre-wrap">${esc(v)}</td></tr>`).join("")}
      </table>
      ${admin ? `<p style="margin-top:20px"><a href="${esc(admin)}#requests" style="background:#156ACC;color:#fff;padding:10px 18px;border-radius:999px;text-decoration:none">Άνοιγμα στο admin</a></p>` : ""}
    </div>`;
    const res = await fetch("https://api.resend.com/emails", {
      method: "POST",
      headers: { Authorization: `Bearer ${key}`, "Content-Type": "application/json" },
      body: JSON.stringify({ from: Deno.env.get("NOTIFY_FROM") || "AthenianKeys <onboarding@resend.dev>", to: [to], subject: title, html, text: lines.join("\n") }),
    }).catch((e) => ({ ok: false, status: String(e) }));
    out.email = (res as Response).ok ? "sent" : `failed ${(res as Response).status}`;
  }

  return new Response(JSON.stringify(out), { headers: { "Content-Type": "application/json" } });
});
