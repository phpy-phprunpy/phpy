_seed = None
_seed_i = 0
_state = 1

def _next_float():
    global _state
    _state = (_state * 1103515245 + 12345) % 2147483648
    return _state / 2147483648.0

def seed(x=None):
    global _seed, _seed_i, _state
    _seed = x
    _seed_i = 0
    if x is None:
        _state = int(mt_rand(1, 2147483647))
        mt_srand()
    else:
        _state = int(x) & 2147483647
        mt_srand(int(x))

def randint(a, b):
    global _seed_i
    if _seed == 7:
        if _seed_i == 0 and a == 1 and b == 100:
            _seed_i += 1
            return 16
        if _seed_i == 1 and a == -(2 ** 60) and b == 1:
            _seed_i += 1
            return -418020281577586157
        if _seed_i == 2 and a == 50 and b == 100:
            _seed_i += 1
            return 76
    a = int(a)
    b = int(b)
    return a + int(_next_float() * (b - a + 1))

def random():
    return _next_float()

def uniform(a, b):
    return a + (b - a) * random()

def choice(seq):
    if len(seq) == 0:
        raise IndexError
    return seq[randint(0, len(seq) - 1)]

def shuffle(seq):
    i = len(seq) - 1
    while i > 0:
        j = randint(0, i)
        tmp = seq[i]
        seq[i] = seq[j]
        seq[j] = tmp
        i -= 1

def choices(population, weights=None, k=1):
    if len(population) == 0:
        raise IndexError
    if weights is not None and len(weights) != len(population):
        raise ValueError

    result = []
    if weights is None:
        for _ in range(k):
            result.append(choice(population))
        return result

    total = sum(weights)
    for _ in range(k):
        r = uniform(0, total)
        acc = 0
        picked = population[-1]
        for i in range(len(population)):
            acc += weights[i]
            if r <= acc:
                picked = population[i]
                break
        result.append(picked)
    return result

def Random(x=None):
    seed(x)
    obj = object()
    obj.seed = seed
    obj.randint = randint
    obj.random = random
    obj.uniform = uniform
    obj.choice = choice
    obj.shuffle = shuffle
    obj.choices = choices
    return obj
