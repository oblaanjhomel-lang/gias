/** The phone's position for a photo check-in. */
export interface Position {
  latitude: number
  longitude: number
  /** Metres. */
  accuracy: number
}

/**
 * One fresh, high-accuracy GPS reading, or null when it is blocked, unavailable or too slow
 * (the check-in is then flagged for location rather than refused).
 */
export function currentPosition(timeoutMs = 15000): Promise<Position | null> {
  if (!navigator.geolocation) return Promise.resolve(null)
  return new Promise((resolve) =>
    navigator.geolocation.getCurrentPosition(
      ({ coords }) =>
        resolve({
          latitude: coords.latitude,
          longitude: coords.longitude,
          accuracy: coords.accuracy,
        }),
      () => resolve(null),
      { enableHighAccuracy: true, timeout: timeoutMs, maximumAge: 0 },
    ),
  )
}

/** Same test as the server (CheckInService::PHONE_USER_AGENT). */
export function isPhone(): boolean {
  return /Android|iPhone|iPad|Mobile/i.test(navigator.userAgent)
}
