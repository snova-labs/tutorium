import { rawApi } from "@/lib/api";
import { pdfDownload } from "@/lib/download";

/** The invoice as a document, rendered by the API from the figures it already published. */
export async function GET(
  _request: Request,
  { params }: RouteContext<"/billing/usage/invoices/[number]">,
) {
  const { number } = await params;

  // Invoice numbers are a prefix, a separator and digits. Anything else never reaches the API.
  if (!/^[A-Z0-9]+-[0-9]+$/.test(number)) {
    return new Response("Not found", { status: 404 });
  }

  const upstream = await rawApi(`usage/invoices/${number}/pdf`);

  if (!upstream.ok) {
    return new Response("Not found", { status: upstream.status === 403 ? 403 : 404 });
  }

  return pdfDownload(upstream, `${number}.pdf`);
}
