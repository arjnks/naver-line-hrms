/**
 * Truncate filenames in the middle so shared prefixes and file extensions/versions stay visible.
 * Example: "employee-employment-contract-2026-signed-v2.pdf" -> "employee-employmen...signed-v2.pdf"
 */
export function middleTruncate(value: string | null | undefined, maxLength = 34): string {
  if (!value) return '-';
  const text = value.trim();
  if (text.length <= maxLength) return text;
  const keepEnd = Math.min(14, Math.max(8, Math.floor(maxLength * 0.4)));
  const keepStart = maxLength - keepEnd - 3;
  if (keepStart <= 4) return text;
  return `${text.slice(0, keepStart)}...${text.slice(text.length - keepEnd)}`;
}
