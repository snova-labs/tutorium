import { rawApi } from "@/lib/api";
import { csvDownload } from "@/lib/download";

/**
 * The learner list as a file.
 *
 * The query string is handed to the API untouched, so the file is built from the very filters
 * and columns the screen is showing. The API validates them; nothing is interpreted here.
 */
export async function GET(request: Request) {
  const query = new URL(request.url).searchParams.toString();
  const upstream = await rawApi(`learners/export${query ? `?${query}` : ""}`);

  if (!upstream.ok) {
    return new Response("Not available", { status: upstream.status === 403 ? 403 : 400 });
  }

  const disposition = upstream.headers.get("Content-Disposition") ?? "";
  const filename = /filename="?([^";]+)"?/.exec(disposition)?.[1] ?? "learners.csv";

  return csvDownload(upstream, filename);
}
