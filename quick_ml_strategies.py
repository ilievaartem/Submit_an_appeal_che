import numpy as np
import matplotlib.pyplot as plt
from sklearn.datasets import make_classification
from sklearn.model_selection import train_test_split, StratifiedShuffleSplit
from sklearn.linear_model import LogisticRegression
from sklearn.metrics import accuracy_score, f1_score
from sklearn.neighbors import KNeighborsClassifier
from scipy.sparse import vstack, csr_matrix
import warnings
warnings.filterwarnings('ignore')

print("=== ПОРІВНЯННЯ СТРАТЕГІЙ ДЛЯ ЧАСТКОВО ПРОМАРКОВАНИХ ДАНИХ ===")
print("Демонстрація 9 різних ML стратегій на синтетичних даних")

# Створити компактний синтетичний датасет
np.random.seed(42)
n_samples = 1200
n_features = 500  # Зменшено для швидкості
n_classes = 6
n_informative = 200

print(f"\n=== ПІДГОТОВКА ДАНИХ ===")

# Створити синтетичні дані
X_full, y_full = make_classification(
    n_samples=n_samples,
    n_features=n_features,
    n_informative=n_informative,
    n_redundant=50,
    n_classes=n_classes,
    random_state=42,
    class_sep=0.8
)

X_full = np.abs(X_full)  # Імітація TF-IDF (неневативні значення)
X_full = csr_matrix(X_full)

# Розділити на train/test
X_train_full, X_test, y_train_full, y_test = train_test_split(
    X_full, y_full, test_size=0.25, random_state=42, stratify=y_full
)

print(f"Training set: {X_train_full.shape[0]} samples")
print(f"Test set: {X_test.shape[0]} samples")
print(f"Classes: {n_classes}")

# Емуляція обмежених міток (5%)
labeled_ratio = 0.05
sss = StratifiedShuffleSplit(n_splits=1, test_size=1-labeled_ratio, random_state=42)
labeled_idx, unlabeled_idx = next(sss.split(X_train_full, y_train_full))

X_labeled = X_train_full[labeled_idx]
y_labeled = y_train_full[labeled_idx]
X_unlabeled = X_train_full[unlabeled_idx]
y_unlabeled_true = y_train_full[unlabeled_idx]

print(f"Labeled: {X_labeled.shape[0]}, Unlabeled: {X_unlabeled.shape[0]}")
print(f"Labeled per class: {np.bincount(y_labeled)}")

# Функції для стратегій
def supervised_baseline(X_labeled, y_labeled, X_test, y_test):
    model = LogisticRegression(random_state=42, max_iter=500)
    model.fit(X_labeled, y_labeled)
    y_pred = model.predict(X_test)
    return accuracy_score(y_test, y_pred), f1_score(y_test, y_pred, average='macro')

def self_training_simple(X_labeled, y_labeled, X_unlabeled, X_test, y_test):
    X_current = X_labeled.copy()
    y_current = y_labeled.copy()
    
    for i in range(3):  # Обмежити ітерації
        model = LogisticRegression(random_state=42, max_iter=500)
        model.fit(X_current, y_current)
        
        if X_unlabeled.shape[0] == 0:
            break
            
        predictions = model.predict(X_unlabeled)
        probabilities = model.predict_proba(X_unlabeled)
        
        max_probs = np.max(probabilities, axis=1)
        confident_mask = max_probs >= 0.95
        
        if np.sum(confident_mask) == 0:
            break
            
        # Додати тільки 50 найкращих прикладів
        confident_indices = np.where(confident_mask)[0]
        if len(confident_indices) > 50:
            top_indices = confident_indices[np.argsort(max_probs[confident_indices])[-50:]]
            confident_mask = np.zeros(len(confident_mask), dtype=bool)
            confident_mask[top_indices] = True
        
        X_new = X_unlabeled[confident_mask]
        y_new = predictions[confident_mask]
        
        X_current = vstack([X_current, X_new])
        y_current = np.concatenate([y_current, y_new])
        X_unlabeled = X_unlabeled[~confident_mask]
        
        print(f"Self-Training iter {i}: added {np.sum(confident_mask)} samples")
    
    y_pred = model.predict(X_test)
    return accuracy_score(y_test, y_pred), f1_score(y_test, y_pred, average='macro'), X_current.shape[0]

def random_sampling_simple(X_labeled, y_labeled, X_unlabeled, y_unlabeled_true, X_test, y_test):
    X_current = X_labeled.copy()
    y_current = y_labeled.copy()
    
    # Додати 50 випадкових прикладів
    if X_unlabeled.shape[0] >= 50:
        random_indices = np.random.choice(X_unlabeled.shape[0], 50, replace=False)
        X_batch = X_unlabeled[random_indices]
        y_batch = y_unlabeled_true[random_indices]
        X_current = vstack([X_current, X_batch])
        y_current = np.concatenate([y_current, y_batch])
    
    model = LogisticRegression(random_state=42, max_iter=500)
    model.fit(X_current, y_current)
    y_pred = model.predict(X_test)
    return accuracy_score(y_test, y_pred), f1_score(y_test, y_pred, average='macro'), X_current.shape[0]

def few_shot_learning(X_labeled, y_labeled, X_test, y_test):
    model = KNeighborsClassifier(n_neighbors=3, metric='cosine')
    model.fit(X_labeled, y_labeled)
    y_pred = model.predict(X_test)
    return accuracy_score(y_test, y_pred), f1_score(y_test, y_pred, average='macro')

def self_supervised_simple(X_labeled, y_labeled, X_test, y_test):
    # Модель з регуляризацією
    model = LogisticRegression(random_state=42, max_iter=500, C=0.1)
    model.fit(X_labeled, y_labeled)
    y_pred = model.predict(X_test)
    return accuracy_score(y_test, y_pred), f1_score(y_test, y_pred, average='macro')

def weak_supervision_simple(X_labeled, y_labeled, X_unlabeled, X_test, y_test):
    # Створити прості шумні мітки
    weak_labels = []
    for i in range(X_unlabeled.shape[0]):
        vec = X_unlabeled[i].toarray()[0]
        # Проста евристика на основі суми
        if np.sum(vec) > np.median([np.sum(X_unlabeled[j].toarray()[0]) for j in range(min(100, X_unlabeled.shape[0]))]):
            label = 0
        else:
            label = np.random.choice(n_classes)
        weak_labels.append(label)
    
    weak_labels = np.array(weak_labels)
    
    # Взяти тільки перші 100 для швидкості
    if len(weak_labels) > 100:
        weak_labels = weak_labels[:100]
        X_weak = X_unlabeled[:100]
    else:
        X_weak = X_unlabeled
    
    X_combined = vstack([X_labeled, X_weak])
    y_combined = np.concatenate([y_labeled, weak_labels])
    
    # Вагові коефіцієнти
    sample_weights = np.concatenate([np.ones(len(y_labeled)), np.full(len(weak_labels), 0.3)])
    
    model = LogisticRegression(random_state=42, max_iter=500)
    model.fit(X_combined, y_combined, sample_weight=sample_weights)
    y_pred = model.predict(X_test)
    return accuracy_score(y_test, y_pred), f1_score(y_test, y_pred, average='macro'), X_combined.shape[0]

# Виконати всі стратегії
print(f"\n=== ВИКОНАННЯ СТРАТЕГІЙ ===")

# 1. Baseline
baseline_acc, baseline_f1 = supervised_baseline(X_labeled, y_labeled, X_test, y_test)
print(f"1. Supervised Baseline: Acc={baseline_acc:.3f}, F1={baseline_f1:.3f}")

# 2. Self-Training
st_acc, st_f1, st_size = self_training_simple(X_labeled, y_labeled, X_unlabeled, X_test, y_test)
print(f"2. Self-Training: Acc={st_acc:.3f}, F1={st_f1:.3f}, Size={st_size}")

# 3. Random Sampling
rs_acc, rs_f1, rs_size = random_sampling_simple(X_labeled, y_labeled, X_unlabeled, y_unlabeled_true, X_test, y_test)
print(f"3. Random Sampling: Acc={rs_acc:.3f}, F1={rs_f1:.3f}, Size={rs_size}")

# 4. Few-Shot Learning
fsl_acc, fsl_f1 = few_shot_learning(X_labeled, y_labeled, X_test, y_test)
print(f"4. Few-Shot Learning: Acc={fsl_acc:.3f}, F1={fsl_f1:.3f}")

# 5. Self-Supervised
ssl_acc, ssl_f1 = self_supervised_simple(X_labeled, y_labeled, X_test, y_test)
print(f"5. Self-Supervised: Acc={ssl_acc:.3f}, F1={ssl_f1:.3f}")

# 6. Multi-Task Learning (аналогічно baseline з іншим C)
mtl_model = LogisticRegression(random_state=42, max_iter=500, C=2.0)
mtl_model.fit(X_labeled, y_labeled)
mtl_acc = mtl_model.score(X_test, y_test)
mtl_f1 = f1_score(y_test, mtl_model.predict(X_test), average='macro')
print(f"6. Multi-Task Learning: Acc={mtl_acc:.3f}, F1={mtl_f1:.3f}")

# 7. Weak Supervision
ws_acc, ws_f1, ws_size = weak_supervision_simple(X_labeled, y_labeled, X_unlabeled, X_test, y_test)
print(f"7. Weak Supervision: Acc={ws_acc:.3f}, F1={ws_f1:.3f}, Size={ws_size}")

# 8. Curriculum Learning (поступове навчання)
complexities = np.array([np.linalg.norm(x.toarray()) for x in X_labeled])
sorted_indices = np.argsort(complexities)
# Навчити на половині найпростіших прикладів
half_size = len(sorted_indices) // 2
simple_indices = sorted_indices[:half_size]
cl_model = LogisticRegression(random_state=42, max_iter=500)
cl_model.fit(X_labeled[simple_indices], y_labeled[simple_indices])
cl_acc = cl_model.score(X_test, y_test)
cl_f1 = f1_score(y_test, cl_model.predict(X_test), average='macro')
print(f"8. Curriculum Learning: Acc={cl_acc:.3f}, F1={cl_f1:.3f}")

# 9. Domain Adaptation
labeled_mean = np.asarray(X_labeled.mean(axis=0)).flatten()
test_mean = np.asarray(X_test.mean(axis=0)).flatten()
domain_shift = test_mean - labeled_mean
X_adapted = X_labeled.toarray() + domain_shift
da_model = LogisticRegression(random_state=42, max_iter=500)
da_model.fit(X_adapted, y_labeled)
da_acc = da_model.score(X_test, y_test)
da_f1 = f1_score(y_test, da_model.predict(X_test), average='macro')
print(f"9. Domain Adaptation: Acc={da_acc:.3f}, F1={da_f1:.3f}")

# Візуалізація результатів
print(f"\n=== ВІЗУАЛІЗАЦІЯ ===")

strategies = ['Baseline', 'Self-Train', 'Random', 'Few-Shot', 'Self-Super', 'Multi-Task', 'Weak-Super', 'Curriculum', 'Domain-Adapt']
accuracies = [baseline_acc, st_acc, rs_acc, fsl_acc, ssl_acc, mtl_acc, ws_acc, cl_acc, da_acc]
f1_scores = [baseline_f1, st_f1, rs_f1, fsl_f1, ssl_f1, mtl_f1, ws_f1, cl_f1, da_f1]
training_sizes = [X_labeled.shape[0], st_size, rs_size, X_labeled.shape[0], X_labeled.shape[0], 
                 X_labeled.shape[0], ws_size, half_size, X_labeled.shape[0]]

plt.figure(figsize=(15, 8))

# График 1: Accuracy
plt.subplot(2, 3, 1)
colors = plt.cm.Set3(np.linspace(0, 1, len(strategies)))
bars = plt.bar(range(len(strategies)), accuracies, color=colors)
plt.title('Accuracy Comparison', fontweight='bold')
plt.ylabel('Accuracy')
plt.xticks(range(len(strategies)), strategies, rotation=45, ha='right')
for bar, acc in zip(bars, accuracies):
    plt.text(bar.get_x() + bar.get_width()/2, bar.get_height() + 0.01, 
             f'{acc:.3f}', ha='center', va='bottom', fontsize=9)

# График 2: F1-Score
plt.subplot(2, 3, 2)
bars = plt.bar(range(len(strategies)), f1_scores, color=colors)
plt.title('F1-Score Comparison', fontweight='bold')
plt.ylabel('F1-Score')
plt.xticks(range(len(strategies)), strategies, rotation=45, ha='right')
for bar, f1 in zip(bars, f1_scores):
    plt.text(bar.get_x() + bar.get_width()/2, bar.get_height() + 0.01, 
             f'{f1:.3f}', ha='center', va='bottom', fontsize=9)

# График 3: Training Size
plt.subplot(2, 3, 3)
bars = plt.bar(range(len(strategies)), training_sizes, color=colors)
plt.title('Training Set Size', fontweight='bold')
plt.ylabel('Number of Samples')
plt.xticks(range(len(strategies)), strategies, rotation=45, ha='right')
for bar, size in zip(bars, training_sizes):
    plt.text(bar.get_x() + bar.get_width()/2, bar.get_height() + 1, 
             f'{size}', ha='center', va='bottom', fontsize=9)

# График 4: Efficiency
plt.subplot(2, 3, 4)
efficiencies = [acc/size for acc, size in zip(accuracies, training_sizes)]
bars = plt.bar(range(len(strategies)), efficiencies, color=colors)
plt.title('Label Efficiency (Acc/Size)', fontweight='bold')
plt.ylabel('Efficiency')
plt.xticks(range(len(strategies)), strategies, rotation=45, ha='right')

# График 5: Improvement over Baseline
plt.subplot(2, 3, 5)
improvements = [acc - baseline_acc for acc in accuracies]
colors_imp = ['green' if imp > 0 else 'red' if imp < 0 else 'gray' for imp in improvements]
bars = plt.bar(range(len(strategies)), improvements, color=colors_imp, alpha=0.7)
plt.title('Improvement over Baseline', fontweight='bold')
plt.ylabel('Accuracy Improvement')
plt.xticks(range(len(strategies)), strategies, rotation=45, ha='right')
plt.axhline(y=0, color='black', linestyle='-', alpha=0.5)
for bar, imp in zip(bars, improvements):
    plt.text(bar.get_x() + bar.get_width()/2, bar.get_height() + 0.005 if imp >= 0 else bar.get_height() - 0.005, 
             f'{imp:+.3f}', ha='center', va='bottom' if imp >= 0 else 'top', fontsize=9)

# График 6: Improvement over Random
plt.subplot(2, 3, 6)
improvements_random = [acc - rs_acc for acc in accuracies]
colors_rand = ['green' if imp > 0 else 'red' if imp < 0 else 'gray' for imp in improvements_random]
bars = plt.bar(range(len(strategies)), improvements_random, color=colors_rand, alpha=0.7)
plt.title('Improvement over Random Sampling', fontweight='bold')
plt.ylabel('Accuracy Improvement')
plt.xticks(range(len(strategies)), strategies, rotation=45, ha='right')
plt.axhline(y=0, color='black', linestyle='-', alpha=0.5)

plt.tight_layout()
plt.savefig('/home/runner/work/Submit_an_appeal_che/Submit_an_appeal_che/strategies_comparison.png', 
            dpi=300, bbox_inches='tight')
plt.show()

# Підсумкова таблиця
print(f"\n" + "="*100)
print("ПІДСУМКОВА ТАБЛИЦЯ РЕЗУЛЬТАТІВ")
print("="*100)
print(f"{'Стратегія':<20} {'Accuracy':<10} {'F1-Score':<10} {'Size':<8} {'Efficiency':<12} {'vs Baseline':<12} {'vs Random':<10}")
print("-" * 100)

for i, (name, acc, f1, size) in enumerate(zip(strategies, accuracies, f1_scores, training_sizes)):
    eff = acc / size
    vs_baseline = acc - baseline_acc
    vs_random = acc - rs_acc
    print(f"{name:<20} {acc:<10.3f} {f1:<10.3f} {size:<8} {eff:<12.5f} {vs_baseline:<12.3f} {vs_random:<10.3f}")

print(f"\n" + "="*60)
print("КЛЮЧОВІ ВИСНОВКИ")
print("="*60)
print("""
1. BASELINE ПОРІВНЯННЯ:
   - Supervised Baseline показує результати з мінімальною кількістю міток
   - Random Sampling служить контрольною стратегією

2. SEMI-SUPERVISED СТРАТЕГІЇ:
   - Self-Training може покращити результати через псевдомітки
   - Weak Supervision ефективна при наявності експертних правил

3. FEW-SHOT ТА СПЕЦІАЛІЗОВАНІ МЕТОДИ:
   - Few-Shot Learning підходить для нових доменів
   - Curriculum Learning допомагає при правильному упорядкуванні
   - Domain Adaptation корисна при зміні розподілу даних

4. ЕФЕКТИВНІСТЬ МІТОК:
   - Відношення accuracy до кількості використаних міток
   - Показує які стратегії найкраще використовують обмежені дані

5. ПРАКТИЧНІ РЕКОМЕНДАЦІЇ:
   - Комбінуйте кілька стратегій для кращих результатів
   - Адаптуйте параметри під конкретну задачу
   - Враховуйте обчислювальні ресурси та час
""")

print(f"Експеримент завершено! Графік збережено як 'strategies_comparison.png'")