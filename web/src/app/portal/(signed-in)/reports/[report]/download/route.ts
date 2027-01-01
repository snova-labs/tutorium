import { isApiError } from "@/lib/api-error";
import { portalRawApi } from "@/lib/portal/api";

/**
 * The report PDF, streamed through this server.
 *
 * The browser never holds the portal token, so it cannot ask the API itself. Streamed rather than
 * buffered: a report is a few hundred kilobytes, and there is no reason for this server to hold
 * one in memory.
 */
export async function GET(_request: Request, { params }: { params: Promise<{ report: string }> }) {
  const { report } = await params;

  try {
    const response = await portalRawApi(`reports/${report}/download`);

    return new Response(response.body, {
      headers: {
        "Content-Type": "application/pdf",
        "Content-Disposition": response.headers.get("content-disposition") ?? "inline",
        "Cache-Control": "no-store",
      },
    });
  } catch (error) {
    if (isApiError(error) && error.status === 404) {
      return new Response("Not found.", { status: 404 });
    }

    throw error;
  }
}
