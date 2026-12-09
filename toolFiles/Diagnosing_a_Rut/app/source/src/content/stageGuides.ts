export type StageGuide = {
  name: string;
  stageNumber: number;
  color: string;
  opening: string;
  description: string;
  quote: string;
  cta: string;
};

export const stageGuides: StageGuide[] = [
  {
    name: '照見',
    stageNumber: 1,
    color: '#F2D990',
    opening: '有些事情，看似已經過去了，卻仍然牽動著我們的心。',
    description: '現在，讓我們先不急著判斷或解決，只是輕輕地把光照向這件事，看看究竟是什麼，讓妳如此在意。',
    quote: '讓我們從照見開始。',
    cta: '開始照見',
  },
  {
    name: '看見',
    stageNumber: 2,
    color: '#8FBFB3',
    opening: '同一件事情，當我們帶著不同的心情去看，眼前的模樣也可能不同。',
    description: '這一次，讓我們試著放下原有的判斷，分清楚實際發生的事，與自己心裡的想法和感受。',
    quote: '先看見事實，再慢慢看見更多。',
    cta: '開始看見',
  },
  {
    name: '看懂',
    stageNumber: 3,
    color: '#91B8D8',
    opening: '當我們開始看清楚一件事，也許就能更理解自己的反應。',
    description: '那些情緒、念頭與期待，可能藏著我們真正重視的事情。讓我們再往內走一點，試著看懂自己。',
    quote: '理解，是另一種溫柔的照見。',
    cta: '開始看懂',
  },
  {
    name: '換位',
    stageNumber: 4,
    color: '#D7A7BA',
    opening: '有時候，困住我們的，不一定只有事情本身，也可能是看待事情的角度。',
    description: '現在，讓我們試著換一個位置，看看還有哪些可能尚未被看見。不必否定自己的感受，也不必急著認同別人。',
    quote: '多一個角度，就多一分選擇的空間。',
    cta: '開始換位',
  },
  {
    name: '選擇',
    stageNumber: 5,
    color: '#9982C7',
    opening: '走到這裡，妳已經陪伴自己，看見了這件事的不同面向。',
    description: '現在，不必急著做出完美的決定。只要回到自己的心，看看此刻的妳，願意為自己選擇什麼。',
    quote: '妳可以帶著覺察，走出自己的下一步。',
    cta: '開始選擇',
  },
];
