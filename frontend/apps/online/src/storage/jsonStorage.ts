/** One JSON value under one key of a Web Storage area (localStorage or sessionStorage). */
export class JsonStorage<T> {
  constructor(private readonly key: string, private readonly area: () => Storage) {}

  read(): T | null {
    const raw = this.area().getItem(this.key)
    return raw === null ? null : (JSON.parse(raw) as T)
  }

  write(value: T): void {
    this.area().setItem(this.key, JSON.stringify(value))
  }

  clear(): void {
    this.area().removeItem(this.key)
  }
}
