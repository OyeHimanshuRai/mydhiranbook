/** An Aadhaar number is 12 digits; spaces and hyphens between the groups are fine (the server applies the same rule). */
export const isAadhaar = (text: string): boolean => /^\d{4}[ -]?\d{4}[ -]?\d{4}$/.test(text.trim());
