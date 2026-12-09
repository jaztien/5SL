type Props = {
  className?: string;
  alt?: string;
};

export function HeartLamp({ className = '', alt = '透明愛心鎢絲燈' }: Props) {
  return (
    <figure className={`heart-lamp ${className}`.trim()}>
      <img src="/assets/heart-lamp-transparent.png" alt={alt} />
    </figure>
  );
}
